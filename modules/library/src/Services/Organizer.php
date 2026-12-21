<?php

namespace Modules\Library\Services;

use Illuminate\Support\Facades\DB;
use Modules\Library\Support\IngestSettings;
use Modules\Library\Support\TextNormalizer;
use RuntimeException;
use Throwable;

/**
 * Decides where a lesson belongs (book by diploma/channel, chapter by axis) and
 * extracts the archiving metadata used by the three assistant audiences.
 */
final class Organizer
{
    public function __construct(
        private readonly AiConfig $ai,
        private readonly IngestSettings $settings,
        private readonly TextNormalizer $normalizer,
        private readonly LibraryService $library,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @param  array<string,mixed>  $lesson  title/summary/html
     * @return array{book:object,chapter:object,meta:array<string,mixed>}
     */
    public function resolve(array $payload, array $lesson): array
    {
        $video = (array) ($payload['video'] ?? []);
        $channel = (string) ($video['channel']['name'] ?? '');
        $name = (string) ($video['name'] ?? '');
        $summary = (string) ($lesson['summary'] ?? '');
        $books = DB::table('library_books')->orderBy('sort_order')->orderBy('title')->get(['id', 'slug', 'title']);

        $meta = [];
        $bookSlug = '';
        $chapterTitle = '';

        try {
            $meta = $this->askModel($books, $channel, $name, $summary);
            $bookSlug = (string) ($meta['book_slug'] ?? '');
            $chapterTitle = trim((string) ($meta['chapter_title'] ?? ''));
        } catch (Throwable) {
            $meta = [];
        }

        $book = $this->findBook($books, $bookSlug);

        if ($book === null) {
            $book = $this->matchBookByText($books, $channel.' '.$name);
        }

        if ($book === null) {
            $default = trim((string) ($this->settings->current()['default_book_slug'] ?? ''));
            $book = $default !== '' ? DB::table('library_books')->where('slug', $default)->first() : null;
        }

        if ($book === null && (bool) $this->settings->current()['auto_create_book'] && $channel !== '') {
            $book = $this->library->upsertBook([
                'title' => $this->cleanBookTitle($channel),
                'summary' => '',
                'status' => 'draft',
                'sort_order' => ((int) DB::table('library_books')->max('sort_order')) + 1,
            ]);
        }

        if ($book === null) {
            throw new RuntimeException('No matching book was found for channel "'.$channel.'".');
        }

        if ($chapterTitle === '') {
            $chapterTitle = 'المحتوى';
        }

        $chapter = $this->resolveChapter($book, $chapterTitle);

        $lessonTitle = trim((string) ($meta['lesson_title'] ?? ''));
        if ($lessonTitle === '' || $lessonTitle === $name) {
            $lessonTitle = trim((string) ($lesson['title'] ?? ''));
        }
        if ($lessonTitle === '') {
            $lessonTitle = $name !== '' ? $name : 'درس';
        }

        $meta['book_slug'] = (string) $book->slug;
        $meta['chapter_title'] = (string) $chapter->title;
        $meta['lesson_title'] = $lessonTitle;

        return [
            'book' => $book,
            'chapter' => $chapter,
            'meta' => $meta,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int,object>  $books
     * @return array<string,mixed>
     */
    private function askModel($books, string $channel, string $name, string $summary): array
    {
        $list = [];
        foreach ($books as $book) {
            $list[] = ['slug' => (string) $book->slug, 'title' => (string) $book->title];
        }

        $prompt = "قائمة الكتب (slug + العنوان):\n".json_encode($list, JSON_UNESCAPED_UNICODE)
            ."\n\nاسم القناة: ".$channel
            ."\nعنوان الفيديو: ".$name
            ."\nملخص المحتوى: ".mb_substr($summary, 0, 1500)
            ."\n\nاختر book_slug من القائمة حصراً (أو اتركه فارغاً إن لم يوجد مناسب).";

        $config = $this->ai->get('organize');
        $client = LlmClient::fromConfig($config);

        return $client->chatJson([
            ['role' => 'system', 'content' => (string) config('library.ai.prompts.organize')],
            ['role' => 'user', 'content' => $prompt],
        ], [
            'temperature' => (float) ($config['options']['temperature'] ?? 0.1),
            'max_tokens' => (int) ($config['options']['max_tokens'] ?? 8192),
            'reasoning_effort' => $config['options']['reasoning_effort'] ?? null,
        ]);
    }

    private function findBook($books, string $slug): ?object
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }

        foreach ($books as $book) {
            if ((string) $book->slug === $slug) {
                return DB::table('library_books')->where('id', $book->id)->first();
            }
        }

        return null;
    }

    private function matchBookByText($books, string $text): ?object
    {
        $haystack = $this->normalizer->normalize($text);
        $best = null;
        $bestScore = 0;

        foreach ($books as $book) {
            $title = $this->normalizer->normalize((string) $book->title);
            $slug = $this->normalizer->normalize((string) $book->slug);
            $tokens = array_values(array_filter(preg_split('/\s+/u', $title) ?: [], fn (string $t): bool => mb_strlen($t) >= 3));
            $score = 0;
            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $score++;
                }
            }
            if ($slug !== '' && str_contains($haystack, $slug)) {
                $score += 3;
            }
            if ($score > $bestScore) {
                $best = $book;
                $bestScore = $score;
            }
        }

        return $bestScore >= 2 ? DB::table('library_books')->where('id', $best->id)->first() : null;
    }

    private function resolveChapter(object $book, string $title): object
    {
        $slug = $this->library->makeSlug($title);

        $existing = DB::table('library_chapters')
            ->where('book_id', $book->id)
            ->where('slug', $slug)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        if (! (bool) $this->settings->current()['auto_create_chapter']) {
            $fallback = DB::table('library_chapters')->where('book_id', $book->id)->orderBy('sort_order')->first();
            if ($fallback !== null) {
                return $fallback;
            }
        }

        return $this->library->upsertChapter($book, [
            'title' => $title,
            'slug' => $slug,
            'status' => 'draft',
            'sort_order' => ((int) DB::table('library_chapters')->where('book_id', $book->id)->max('sort_order')) + 1,
        ]);
    }

    private function cleanBookTitle(string $channel): string
    {
        $title = trim(preg_replace('/\s*[-–]\s*\d+\s*$/u', '', $channel) ?? $channel);

        return $title !== '' ? $title : $channel;
    }
}
