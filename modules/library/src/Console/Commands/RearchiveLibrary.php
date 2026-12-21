<?php

namespace Modules\Library\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Library\Services\AiConfig;
use Modules\Library\Services\LessonIndexer;
use Modules\Library\Services\LlmClient;
use Throwable;

/**
 * Re-analyses existing lessons to fill library_lesson_meta (topics, concepts,
 * audience, outcomes...) without touching their content, then re-indexes them.
 */
final class RearchiveLibrary extends Command
{
    protected $signature = 'library:rearchive
        {--book= : Limit to one book slug}
        {--lesson= : Limit to one lesson slug}
        {--limit=0 : Stop after this many lessons (0 = all)}';

    protected $description = 'Analyse existing Library lessons and fill the detailed archiving metadata.';

    public function handle(AiConfig $ai, LessonIndexer $indexer): int
    {
        $query = DB::table('library_lessons as l')
            ->join('library_chapters as c', 'c.id', '=', 'l.chapter_id')
            ->join('library_books as b', 'b.id', '=', 'c.book_id')
            ->select('l.*', 'b.slug as book_slug', 'b.title as book_title', 'c.title as chapter_title');

        $book = trim((string) $this->option('book'));
        if ($book !== '') {
            $query->where('b.slug', $book);
        }

        $lesson = trim((string) $this->option('lesson'));
        if ($lesson !== '') {
            $query->where('l.slug', $lesson);
        }

        $limit = max(0, (int) $this->option('limit'));
        if ($limit > 0) {
            $query->limit($limit);
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            $this->info('No lessons to re-archive.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();
        $failed = 0;

        $query->orderBy('l.id')->chunk(25, function ($lessons) use ($ai, $indexer, $bar, &$failed): void {
            foreach ($lessons as $row) {
                try {
                    $meta = $this->analyze($ai, $row);
                    $this->saveMeta((int) $row->id, $meta);
                    $indexer->index($row);
                } catch (Throwable $exception) {
                    $failed++;
                    $this->newLine();
                    $this->error('Lesson '.$row->id.': '.$exception->getMessage());
                }
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf('Re-archived %d lesson(s), %d failed.', $total - $failed, $failed));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string,mixed> */
    private function analyze(AiConfig $ai, object $lesson): array
    {
        $config = $ai->get('organize');
        $client = LlmClient::fromConfig($config);
        $snippet = mb_substr($this->plain((string) $lesson->content), 0, 6000);

        $prompt = "الكتاب الحالي: {$lesson->book_title} ({$lesson->book_slug})"
            ."\nالفصل الحالي: {$lesson->chapter_title}"
            ."\nعنوان الدرس الحالي: {$lesson->title}"
            ."\nملخص الدرس: ".(string) $lesson->summary
            ."\n\nمقتطف من المحتوى:\n".$snippet
            ."\n\nأخرج بيانات الأرشفة فقط (سيتم تجاهل book_slug و chapter_title).";

        $meta = $client->chatJson([
            ['role' => 'system', 'content' => (string) config('library.ai.prompts.organize')],
            ['role' => 'user', 'content' => $prompt],
        ], [
            'temperature' => (float) ($config['options']['temperature'] ?? 0.1),
            'max_tokens' => (int) ($config['options']['max_tokens'] ?? 8192),
            'reasoning_effort' => $config['options']['reasoning_effort'] ?? null,
        ]);

        $meta['lesson_title'] = (string) $lesson->title;
        $meta['book_slug'] = (string) $lesson->book_slug;
        $meta['chapter_title'] = (string) $lesson->chapter_title;

        return $meta;
    }

    /** @param array<string,mixed> $meta */
    private function saveMeta(int $lessonId, array $meta): void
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

    private function plain(string $html): string
    {
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $text = preg_replace('/<\/?(p|div|br|h[1-6]|li|tr|blockquote)[^>]*>/i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
