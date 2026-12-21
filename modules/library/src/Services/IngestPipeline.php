<?php

namespace Modules\Library\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Library\Support\IngestSettings;
use RuntimeException;
use Throwable;

/**
 * Webhook -> transcript -> correction -> academic rewrite -> archiving -> publish
 * -> chunking + embeddings. Each step is recorded on the ingest job so it can
 * be resumed or retried.
 */
final class IngestPipeline
{
    public function __construct(
        private readonly AiConfig $ai,
        private readonly IngestSettings $settings,
        private readonly TranscriptReader $reader,
        private readonly Chunker $chunker,
        private readonly Organizer $organizer,
        private readonly LibraryService $library,
        private readonly LessonIndexer $indexer,
    ) {}

    public function process(int $jobId): void
    {
        $job = DB::table('library_ingest_jobs')->where('id', $jobId)->first();

        if ($job === null) {
            throw new RuntimeException('Ingest job #'.$jobId.' was not found.');
        }

        if ($job->status === 'done') {
            return;
        }

        $this->save($jobId, [
            'status' => 'processing',
            'stage' => 'fetch',
            'attempts' => (int) $job->attempts + 1,
            'started_at' => now(),
            'finished_at' => null,
            'error' => null,
        ]);

        try {
            $payload = json_decode((string) $job->payload, true);
            $payload = is_array($payload) ? $payload : [];

            $text = $this->reader->read($payload);
            $text = trim($text);
            $maxChars = max(1000, (int) $this->settings->current()['max_text_chars']);

            if (mb_strlen($text) > $maxChars) {
                $text = mb_substr($text, 0, $maxChars);
            }

            if (mb_strlen($text) < 80) {
                throw new RuntimeException('The transcript is too short to build a lesson.');
            }

            $this->save($jobId, ['source_text' => $text, 'stage' => 'correct']);

            // Resume from the last completed stage instead of re-correcting a
            // long transcript after a later failure.
            $corrected = trim((string) $job->corrected_text);
            if ($corrected === '') {
                $corrected = $this->correct($text);
                $this->save($jobId, ['corrected_text' => $corrected]);
            }
            $this->save($jobId, ['stage' => 'rewrite']);

            $rewritten = trim((string) $job->rewritten_html);
            if ($rewritten !== '') {
                $draft = json_decode((string) $job->metadata, true);
                $draft = is_array($draft) ? $draft : [];
                $lesson = [
                    'title' => (string) ($draft['draft_title'] ?? ''),
                    'summary' => (string) ($draft['draft_summary'] ?? ''),
                    'html' => $rewritten,
                ];
            } else {
                $lesson = $this->rewrite($corrected, (string) ($payload['video']['name'] ?? ''));
                $this->save($jobId, [
                    'rewritten_html' => $lesson['html'],
                    'metadata' => json_encode([
                        'draft_title' => $lesson['title'],
                        'draft_summary' => $lesson['summary'],
                    ], JSON_UNESCAPED_UNICODE),
                ]);
            }
            $this->save($jobId, ['stage' => 'organize']);

            $resolved = $this->organizer->resolve($payload, $lesson);
            $book = $resolved['book'];
            $chapter = $resolved['chapter'];
            $meta = $resolved['meta'];

            $uuid = strtolower(trim((string) ($payload['video']['uuid'] ?? $job->video_uuid)));
            $uuid = (string) preg_replace('/[^a-z0-9-]/i', '', $uuid);
            $lessonSlug = 'v-'.$uuid;

            $existing = DB::table('library_lessons')->where('slug', $lessonSlug)->first();
            if ($existing !== null) {
                $chapterRow = DB::table('library_chapters')->where('id', $existing->chapter_id)->first();
                if ($chapterRow !== null) {
                    $chapter = $chapterRow;
                }
            }

            $sortOrder = $existing !== null
                ? (int) $existing->sort_order
                : ((int) DB::table('library_lessons')->where('chapter_id', $chapter->id)->max('sort_order')) + 1;

            $status = (string) ($this->settings->current()['publish_status'] ?? 'draft');
            $status = in_array($status, ['draft', 'published'], true) ? $status : 'draft';

            $lessonRow = $this->library->upsertLesson($chapter, [
                'id' => $existing !== null ? (int) $existing->id : 0,
                'slug' => $lessonSlug,
                'title' => (string) ($meta['lesson_title'] ?? $lesson['title']),
                'summary' => (string) ($lesson['summary'] ?? ''),
                'content_html' => (string) $lesson['html'],
                'status' => $status,
                'sort_order' => $sortOrder,
            ]);

            $this->saveLessonMeta((int) $lessonRow->id, $meta);

            $this->save($jobId, [
                'book_id' => (int) $book->id,
                'chapter_id' => (int) $chapter->id,
                'lesson_id' => (int) $lessonRow->id,
                'metadata' => json_encode($meta, JSON_UNESCAPED_UNICODE),
                'stage' => 'index',
            ]);

            $indexError = null;
            try {
                $this->indexer->index($lessonRow);
            } catch (Throwable $exception) {
                $indexError = 'index: '.$exception->getMessage();
                Log::warning('Library ingest indexing failed.', ['job' => $jobId, 'error' => $exception->getMessage()]);
            }

            $this->save($jobId, [
                'status' => 'done',
                'stage' => 'done',
                'error' => $indexError,
                'finished_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $this->save($jobId, [
                'status' => 'failed',
                'error' => mb_substr($exception->getMessage(), 0, 2000),
                'finished_at' => now(),
            ]);

            throw $exception;
        }
    }

    private function correct(string $text): string
    {
        $config = $this->ai->get('correct');
        $client = LlmClient::fromConfig($config);
        $options = [
            'temperature' => (float) ($config['options']['temperature'] ?? 0.1),
            'max_tokens' => (int) ($config['options']['max_tokens'] ?? 16384),
            'reasoning_effort' => $config['options']['reasoning_effort'] ?? null,
        ];
        // z4flash spends tokens on reasoning, so keep model calls small enough
        // that the corrected text is never truncated.
        $chunks = mb_strlen($text) > 4500
            ? $this->chunker->splitText($text, 4500, 200)
            : [$text];

        $output = [];
        $failures = 0;
        $lastError = null;

        foreach ($chunks as $chunk) {
            try {
                $corrected = trim($client->chat([
                    ['role' => 'system', 'content' => (string) config('library.ai.prompts.correct')],
                    ['role' => 'user', 'content' => $chunk],
                ], $options));
            } catch (Throwable $exception) {
                $corrected = '';
                $failures++;
                $lastError = $exception->getMessage();
            }

            $output[] = mb_strlen($corrected) >= (int) (mb_strlen($chunk) * 0.4) ? $corrected : $chunk;
        }

        if ($failures === count($chunks)) {
            throw new RuntimeException('Correction stage failed: '.($lastError ?? 'unknown error'));
        }

        return implode("\n\n", $output);
    }

    /** @return array{title:string,summary:string,html:string} */
    private function rewrite(string $text, string $fallbackTitle = ''): array
    {
        $client = LlmClient::fromConfig($this->ai->get('rewrite'));

        if (mb_strlen($text) <= 10000) {
            $single = $this->rewriteChunkSafe($client, $text, false);
            if ($single['title'] === '') {
                $single['title'] = $fallbackTitle !== '' ? $fallbackTitle : $this->fallbackTitle($text);
            }

            return $single;
        }

        $chunks = $this->chunker->splitText($text, 10000, 300);
        $title = '';
        $summary = '';
        $html = '';
        $summaries = [];

        foreach ($chunks as $index => $chunk) {
            $part = $this->rewriteChunkSafe($client, $chunk, $index > 0);
            if ($index === 0) {
                $title = $part['title'];
                $summary = $part['summary'];
            }
            if ($part['summary'] !== '') {
                $summaries[] = $part['summary'];
            }
            $html .= $part['html'];
        }

        // A lecture's title must describe the whole lecture, not its first
        // minutes. Summarise the per-section summaries once.
        $final = $this->finalizeLesson($client, $fallbackTitle, $summaries, $text);

        return [
            'title' => $final['title'] !== ''
                ? $final['title']
                : ($title !== '' ? $title : ($fallbackTitle !== '' ? $fallbackTitle : $this->fallbackTitle($text))),
            'summary' => $final['summary'] !== '' ? $final['summary'] : $summary,
            'html' => $html !== '' ? $html : $this->fallbackHtml($text),
        ];
    }

    /** @return array{title:string,summary:string,html:string} */
    private function rewriteChunk(LlmClient $client, string $text, bool $continuation = false): array
    {
        $instruction = $continuation
            ? 'هذا جزء تالٍ من الدرس. أعد صياغته بنفس الأسلوب، وأخرج JSON بالمفاتيح نفسها: اترك title فارغاً، واجعل summary ملخصاً موجزاً لهذا الجزء فقط.'
            : 'حوّل النص التالي إلى درس أكاديمي منظم.';

        $config = $this->ai->get('rewrite');
        $options = [
            'temperature' => (float) ($config['options']['temperature'] ?? 0.3),
            'max_tokens' => (int) ($config['options']['max_tokens'] ?? 16384),
            'reasoning_effort' => $config['options']['reasoning_effort'] ?? null,
        ];

        try {
            $data = $client->chatJson([
                ['role' => 'system', 'content' => (string) config('library.ai.prompts.rewrite')],
                ['role' => 'user', 'content' => $instruction."\n\n".$text],
            ], $options);
        } catch (Throwable $exception) {
            throw new RuntimeException('Rewrite stage failed: '.$exception->getMessage(), 0, $exception);
        }

        $html = trim((string) ($data['html'] ?? ''));

        return [
            'title' => trim((string) ($data['title'] ?? '')),
            'summary' => trim((string) ($data['summary'] ?? '')),
            'html' => $html !== '' ? $html : $this->fallbackHtml($text),
        ];
    }

    /**
     * Never let one malformed model answer fail a whole lecture: retry the
     * chunk on a smaller window, then fall back to plain paragraphs.
     *
     * @return array{title:string,summary:string,html:string}
     */
    private function rewriteChunkSafe(LlmClient $client, string $text, bool $continuation): array
    {
        try {
            return $this->rewriteChunk($client, $text, $continuation);
        } catch (Throwable $exception) {
            Log::warning('Library rewrite chunk failed; retrying smaller.', [
                'chars' => mb_strlen($text),
                'error' => $exception->getMessage(),
            ]);

            if (mb_strlen($text) > 2500) {
                $html = '';
                foreach ($this->chunker->splitText($text, 2500, 150) as $part) {
                    try {
                        $result = $this->rewriteChunk($client, $part, true);
                        $html .= $result['html'];
                    } catch (Throwable) {
                        $html .= $this->fallbackHtml($part);
                    }
                }

                return ['title' => '', 'summary' => '', 'html' => $html];
            }

            return ['title' => '', 'summary' => '', 'html' => $this->fallbackHtml($text)];
        }
    }

    /**
     * Builds one title and one summary for the whole lecture from the section
     * summaries, instead of reusing the opening minutes.
     *
     * @param  list<string>  $summaries
     * @return array{title:string,summary:string}
     */
    private function finalizeLesson(LlmClient $client, string $fallbackTitle, array $summaries, string $text): array
    {
        $joined = implode("\n- ", array_slice($summaries, 0, 40));
        $mid = intdiv(mb_strlen($text), 2);
        $sample = mb_substr($text, 0, 1500)
            ."\n...\n".mb_substr($text, $mid, 1500)
            ."\n...\n".mb_substr($text, max(0, mb_strlen($text) - 1500));

        $prompt = 'عنوان الفيديو: '.($fallbackTitle !== '' ? $fallbackTitle : '(بدون)')
            ."\n\nملخصات أجزاء الدرس:\n- ".($joined !== '' ? $joined : '(بدون)')
            ."\n\nمقتطفات من المحتوى:\n".$sample
            ."\n\nأخرج JSON فقط بالمفاتيح: {\"title\":\"عنوان أكاديمي شامل للدرس\",\"summary\":\"ملخص من 3-5 أسطر يغطي الدرس كله\"}";

        $config = $this->ai->get('rewrite');

        try {
            $data = $client->chatJson([
                ['role' => 'system', 'content' => 'أنت محرر أكاديمي. أخرج JSON فقط بلا أي نص خارج JSON.'],
                ['role' => 'user', 'content' => $prompt],
            ], [
                'temperature' => 0.2,
                'max_tokens' => 2048,
                'reasoning_effort' => $config['options']['reasoning_effort'] ?? null,
            ]);

            return [
                'title' => trim((string) ($data['title'] ?? '')),
                'summary' => trim((string) ($data['summary'] ?? '')),
            ];
        } catch (Throwable $exception) {
            Log::warning('Library final lesson summary failed.', ['error' => $exception->getMessage()]);

            return [
                'title' => $fallbackTitle,
                'summary' => implode(' ', array_slice($summaries, 0, 3)),
            ];
        }
    }

    private function fallbackTitle(string $text): string
    {
        $first = trim((string) (preg_split('/\n+/u', $text)[0] ?? ''));
        $first = mb_substr($first, 0, 120);

        return $first !== '' ? $first : 'درس';
    }

    private function fallbackHtml(string $text): string
    {
        $paragraphs = preg_split('/\n{2,}/u', trim($text)) ?: [$text];
        $html = '';
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph !== '') {
                $html .= '<p>'.nl2br(htmlspecialchars($paragraph, ENT_QUOTES | ENT_HTML5, 'UTF-8')).'</p>';
            }
        }

        return $html !== '' ? $html : '<p>'.htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>';
    }

    /** @param array<string,mixed> $meta */
    private function saveLessonMeta(int $lessonId, array $meta): void
    {
        $audience = $meta['audience'] ?? [];
        $audience = is_array($audience) ? implode(',', array_map('strval', $audience)) : (string) $audience;

        DB::table('library_lesson_meta')->updateOrInsert(
            ['lesson_id' => $lessonId],
            [
                'metadata' => json_encode($meta, JSON_UNESCAPED_UNICODE),
                'audience' => mb_substr($audience, 0, 64),
                'level' => mb_substr((string) ($meta['level'] ?? ''), 0, 24),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /** @param array<string,mixed> $values */
    private function save(int $jobId, array $values): void
    {
        $values['updated_at'] = now();
        DB::table('library_ingest_jobs')->where('id', $jobId)->update($values);
    }
}
