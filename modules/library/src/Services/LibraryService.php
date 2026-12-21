<?php

namespace Modules\Library\Services;

use App\Platform\Core\Hooks\HookManager;
use App\Platform\Core\Localization\PlatformLocale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Library\Support\HtmlSanitizer;
use Modules\Library\Support\PageSplitter;
use Modules\Library\Support\Settings;
use Modules\Library\Support\TextNormalizer;
use RuntimeException;
use Throwable;

/**
 * Content service for the library. Handles the bilingual base + translation
 * model (mirroring the platform Blog pattern), sanitizes HTML, precomputes reader
 * pages per locale and keeps the search index in sync.
 */
final class LibraryService
{
    public function __construct(
        private readonly Settings $settings,
        private readonly HtmlSanitizer $sanitizer,
        private readonly PageSplitter $splitter,
        private readonly TextNormalizer $normalizer,
        private readonly SearchService $search,
        private readonly HookManager $hooks,
        private readonly PlatformLocale $platformLocale,
    ) {}

    public function defaultLocale(): string
    {
        try {
            return $this->platformLocale->defaultCode();
        } catch (Throwable) {
            return 'ar';
        }
    }

    /** @return list<string> */
    public function availableLocales(): array
    {
        try {
            return $this->platformLocale->available();
        } catch (Throwable) {
            return [$this->defaultLocale()];
        }
    }

    public function makeSlug(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return 'item-'.Str::lower(Str::random(8));
        }

        $value = (string) preg_replace('/\s+/u', '-', $value);
        $value = $this->transliterate($value);
        $value = (string) preg_replace('/[^\p{L}\p{N}\-_]+/u', '', $value);
        $value = trim((string) preg_replace('/-+/', '-', $value), '-');
        $value = mb_strtolower($value, 'UTF-8');

        return $value !== '' ? $value : 'item-'.Str::lower(Str::random(8));
    }

    /**
     * Arabic/Persian to Latin transliteration so URLs stay readable and stable.
     * Mirrors the browser helper in resources/assets/library-admin.js.
     */
    private function transliterate(string $value): string
    {
        $map = [
            'ء' => 'a', 'آ' => 'a', 'أ' => 'a', 'ؤ' => 'w', 'إ' => 'i', 'ئ' => 'y',
            'ا' => 'a', 'ب' => 'b', 'ة' => 'a', 'ت' => 't', 'ث' => 'th', 'ج' => 'j',
            'ح' => 'h', 'خ' => 'kh', 'د' => 'd', 'ذ' => 'dh', 'ر' => 'r', 'ز' => 'z',
            'س' => 's', 'ش' => 'sh', 'ص' => 's', 'ض' => 'd', 'ط' => 't', 'ظ' => 'z',
            'ع' => 'a', 'غ' => 'gh', 'ف' => 'f', 'ق' => 'q', 'ك' => 'k', 'ل' => 'l',
            'م' => 'm', 'ن' => 'n', 'ه' => 'h', 'و' => 'w', 'ى' => 'a', 'ي' => 'y',
            'پ' => 'p', 'چ' => 'ch', 'ڤ' => 'v', 'گ' => 'g', 'ک' => 'k', 'ی' => 'y',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5',
            '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5',
            '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ];

        $value = (string) preg_replace('/(^|[\s_-])ال(?=[\x{0621}-\x{064a}])/u', '$1al-', $value);
        $value = strtr($value, $map);
        $value = (string) preg_replace('/[\x{0300}-\x{036f}\x{064b}-\x{065f}\x{0670}\x{06d6}-\x{06ed}\x{0640}]/u', '', $value);

        return $value;
    }

    private function uniqueSlug(string $table, string $slug, ?int $ignoreId = null, ?string $scopeColumn = null, ?int $scopeValue = null): string
    {
        $candidate = $slug;
        $attempts = 0;
        while (true) {
            $query = DB::table($table)->where('slug', $candidate);
            if ($ignoreId !== null) {
                $query->where('id', '!=', $ignoreId);
            }
            if ($scopeColumn !== null && $scopeValue !== null) {
                $query->where($scopeColumn, $scopeValue);
            }
            if (! $query->exists()) {
                return $candidate;
            }
            $attempts++;
            $candidate = $slug.'-'.Str::lower(Str::random(4));
            if ($attempts > 5) {
                return $slug.'-'.Str::lower(Str::random(8));
            }
        }
    }

    /** @param array<string,mixed> $data */
    public function upsertBook(array $data): object
    {
        $locale = $this->normalizeLocale((string) ($data['locale'] ?? $this->defaultLocale()));
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException(__('library::api.book_title_required'));
        }
        $title = $this->guardText($title);
        $idInput = (int) ($data['id'] ?? 0);
        $providedSlug = trim((string) ($data['slug'] ?? ''));
        $existing = $idInput > 0
            ? DB::table('library_books')->where('id', $idInput)->first()
            : ($providedSlug !== '' ? DB::table('library_books')->where('slug', $this->makeSlug($providedSlug))->first() : null);
        $slug = $this->makeSlug($this->slugSource($data, $existing, $title));
        $slug = $this->uniqueSlug('library_books', $slug, $existing->id ?? null);
        $status = $this->normalizeStatus((string) ($data['status'] ?? $this->defaultStatus()));
        $now = now();

        if ($existing === null) {
            $id = DB::table('library_books')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'slug' => $slug,
                'locale' => $locale,
                'title' => mb_substr($title, 0, 255),
                'summary' => $this->guardOptionalText($data['summary'] ?? null),
                'cover_path' => $this->nullable($data['cover_path'] ?? null),
                'cover_alt' => $this->nullable($data['cover_alt'] ?? null),
                'status' => $status,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $id = (int) $existing->id;
            DB::table('library_books')->where('id', $id)->update([
                'locale' => $locale,
                'title' => mb_substr($title, 0, 255),
                'summary' => $this->guardOptionalText($data['summary'] ?? null),
                'cover_path' => $this->nullable($data['cover_path'] ?? null),
                'cover_alt' => $this->nullable($data['cover_alt'] ?? null),
                'status' => $status,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'updated_at' => $now,
            ]);
        }

        foreach ($this->translations($data) as $translationLocale => $translation) {
            if ($translationLocale === $locale) {
                continue;
            }
            $this->upsertBookTranslation($id, $translationLocale, $translation);
        }

        $book = DB::table('library_books')->where('id', $id)->first();
        $this->fire('book.updated', ['book_id' => $id, 'slug' => $book->slug, 'status' => $book->status]);
        if ($status === 'published' && ($existing->status ?? '') !== 'published') {
            $this->fire('book.published', ['book_id' => $id, 'slug' => $book->slug]);
        }

        return $book;
    }

    /** @param array<string,mixed> $data */
    private function upsertBookTranslation(int $bookId, string $locale, array $data): void
    {
        $now = now();
        $values = [
            'slug' => $this->nullable($data['slug'] ?? null),
            'title' => $this->guardOptionalText($data['title'] ?? null),
            'summary' => $this->guardOptionalText($data['summary'] ?? null),
            'cover_path' => $this->nullable($data['cover_path'] ?? null),
            'cover_alt' => $this->nullable($data['cover_alt'] ?? null),
            'seo_title' => $this->nullable($data['seo_title'] ?? null),
            'seo_description' => $this->nullable($data['seo_description'] ?? null),
            'updated_at' => $now,
        ];

        $existing = DB::table('library_book_translations')->where('book_id', $bookId)->where('locale', $locale)->first();
        if ($existing === null) {
            DB::table('library_book_translations')->insert($values + [
                'book_id' => $bookId,
                'locale' => $locale,
                'created_at' => $now,
            ]);
        } else {
            DB::table('library_book_translations')->where('id', $existing->id)->update($values);
        }
    }

    /** @param array<string,mixed> $data */
    public function upsertChapter(object $book, array $data): object
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException(__('library::api.chapter_title_required'));
        }
        $title = $this->guardText($title);
        $locale = (string) ($book->locale ?: $this->defaultLocale());
        $idInput = (int) ($data['id'] ?? 0);
        $providedSlug = trim((string) ($data['slug'] ?? ''));
        $existing = $idInput > 0
            ? DB::table('library_chapters')->where('id', $idInput)->first()
            : ($providedSlug !== '' ? DB::table('library_chapters')->where('book_id', $book->id)->where('slug', $this->makeSlug($providedSlug))->first() : null);
        $slug = $this->makeSlug($this->slugSource($data, $existing, $title));
        $slug = $this->uniqueSlug('library_chapters', $slug, $existing->id ?? null, 'book_id', (int) $book->id);
        $status = $this->normalizeStatus((string) ($data['status'] ?? $this->defaultStatus()));
        $now = now();

        if ($existing === null) {
            $id = DB::table('library_chapters')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'book_id' => (int) $book->id,
                'slug' => $slug,
                'locale' => $locale,
                'title' => mb_substr($title, 0, 255),
                'summary' => $this->guardOptionalText($data['summary'] ?? null),
                'status' => $status,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $id = (int) $existing->id;
            DB::table('library_chapters')->where('id', $id)->update([
                'locale' => $locale,
                'title' => mb_substr($title, 0, 255),
                'summary' => $this->guardOptionalText($data['summary'] ?? null),
                'status' => $status,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'updated_at' => $now,
            ]);
        }

        foreach ($this->translations($data) as $translationLocale => $translation) {
            if ($translationLocale === $locale) {
                continue;
            }
            $this->upsertChapterTranslation($id, $translationLocale, $translation);
        }

        $chapter = DB::table('library_chapters')->where('id', $id)->first();
        $this->fire('book.updated', ['book_id' => (int) $book->id, 'chapter_id' => $id]);

        return $chapter;
    }

    /** @param array<string,mixed> $data */
    private function upsertChapterTranslation(int $chapterId, string $locale, array $data): void
    {
        $now = now();
        $values = [
            'slug' => $this->nullable($data['slug'] ?? null),
            'title' => $this->guardOptionalText($data['title'] ?? null),
            'summary' => $this->guardOptionalText($data['summary'] ?? null),
            'updated_at' => $now,
        ];
        $existing = DB::table('library_chapter_translations')->where('chapter_id', $chapterId)->where('locale', $locale)->first();
        if ($existing === null) {
            DB::table('library_chapter_translations')->insert($values + [
                'chapter_id' => $chapterId,
                'locale' => $locale,
                'created_at' => $now,
            ]);
        } else {
            DB::table('library_chapter_translations')->where('id', $existing->id)->update($values);
        }
    }

    /** @param array<string,mixed> $data */
    public function upsertLesson(object $chapter, array $data): object
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException(__('library::api.lesson_title_required'));
        }
        $title = $this->guardText($title);
        $baseLocale = (string) ($chapter->locale ?: $this->defaultLocale());
        $idInput = (int) ($data['id'] ?? 0);
        $providedSlug = trim((string) ($data['slug'] ?? ''));
        $existing = $idInput > 0
            ? DB::table('library_lessons')->where('id', $idInput)->first()
            : ($providedSlug !== '' ? DB::table('library_lessons')->where('chapter_id', $chapter->id)->where('slug', $this->makeSlug($providedSlug))->first() : null);
        $slug = $this->makeSlug($this->slugSource($data, $existing, $title));
        $slug = $this->uniqueSlug('library_lessons', $slug, $existing->id ?? null, 'chapter_id', (int) $chapter->id);
        $status = $this->normalizeStatus((string) ($data['status'] ?? $this->defaultStatus()));
        $now = now();

        $content = $this->sanitizer->sanitize((string) ($data['content_html'] ?? $data['content'] ?? ''));
        $pages = $this->splitter->split($content, (int) $this->settings->current()['words_per_page']);
        $wordCount = array_sum(array_column($pages, 'words'));
        $pageCount = count($pages);

        if ($existing === null) {
            $id = DB::table('library_lessons')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'chapter_id' => (int) $chapter->id,
                'slug' => $slug,
                'locale' => $baseLocale,
                'title' => mb_substr($title, 0, 255),
                'summary' => $this->guardOptionalText($data['summary'] ?? null),
                'content' => $content,
                'content_format' => 'html',
                'word_count' => $wordCount,
                'page_count' => $pageCount,
                'status' => $status,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $id = (int) $existing->id;
            DB::table('library_lessons')->where('id', $id)->update([
                'locale' => $baseLocale,
                'title' => mb_substr($title, 0, 255),
                'summary' => $this->guardOptionalText($data['summary'] ?? null),
                'content' => $content,
                'content_format' => 'html',
                'word_count' => $wordCount,
                'page_count' => $pageCount,
                'status' => $status,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'updated_at' => $now,
            ]);
        }

        $this->storePages($id, $baseLocale, $pages);
        $this->search->indexLesson($id, $baseLocale, $title, (string) ($data['summary'] ?? ''), $content);

        foreach ($this->translations($data) as $translationLocale => $translation) {
            if ($translationLocale === $baseLocale) {
                continue;
            }
            $this->saveLessonTranslation($id, $translationLocale, $translation);
        }

        $lesson = DB::table('library_lessons')->where('id', $id)->first();
        $this->fire('lesson.updated', ['lesson_id' => $id, 'chapter_id' => (int) $chapter->id, 'locale' => $baseLocale]);

        return $lesson;
    }

    /** @param array<string,mixed> $data */
    private function saveLessonTranslation(int $lessonId, string $locale, array $data): void
    {
        $now = now();
        $content = $this->sanitizer->sanitize((string) ($data['content_html'] ?? $data['content'] ?? ''));
        $pages = $this->splitter->split($content, (int) $this->settings->current()['words_per_page']);
        $wordCount = array_sum(array_column($pages, 'words'));
        $pageCount = count($pages);

        $values = [
            'slug' => $this->nullable($data['slug'] ?? null),
            'title' => $this->guardOptionalText($data['title'] ?? null),
            'summary' => $this->guardOptionalText($data['summary'] ?? null),
            'content' => $content,
            'content_format' => 'html',
            'word_count' => $wordCount,
            'page_count' => $pageCount,
            'updated_at' => $now,
        ];

        $existing = DB::table('library_lesson_translations')->where('lesson_id', $lessonId)->where('locale', $locale)->first();
        if ($existing === null) {
            DB::table('library_lesson_translations')->insert($values + [
                'lesson_id' => $lessonId,
                'locale' => $locale,
                'created_at' => $now,
            ]);
        } else {
            DB::table('library_lesson_translations')->where('id', $existing->id)->update($values);
        }

        $this->storePages($lessonId, $locale, $pages);
        $this->search->indexLesson(
            $lessonId,
            $locale,
            (string) ($data['title'] ?? ''),
            (string) ($data['summary'] ?? ''),
            $content,
        );
    }

    /** @param list<array{html:string,words:int}> $pages */
    private function storePages(int $lessonId, string $locale, array $pages): void
    {
        DB::table('library_lesson_pages')->where('lesson_id', $lessonId)->where('locale', $locale)->delete();
        $now = now();
        foreach ($pages as $index => $page) {
            DB::table('library_lesson_pages')->insert([
                'lesson_id' => $lessonId,
                'locale' => $locale,
                'page_number' => $index + 1,
                'content' => $page['html'],
                'word_count' => (int) $page['words'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function reindexAll(?string $bookSlug = null): array
    {
        $query = DB::table('library_lessons as l')
            ->join('library_chapters as c', 'c.id', '=', 'l.chapter_id')
            ->join('library_books as b', 'b.id', '=', 'c.book_id')
            ->when($bookSlug !== null, fn ($builder) => $builder->where('b.slug', $bookSlug));

        $lessons = $query->get(['l.*']);
        $lessonsCount = 0;
        foreach ($lessons as $lesson) {
            $this->reindexLesson($lesson);
            $lessonsCount++;
        }

        $media = DB::table('library_media')->whereNotNull('lesson_id')->get();
        foreach ($media as $row) {
            $this->search->indexMedia($row);
        }

        $this->fire('search.reindexed', ['lessons' => $lessonsCount, 'media' => $media->count()]);

        return ['lessons' => $lessonsCount, 'media' => $media->count()];
    }

    public function reindexLesson(object $lesson): void
    {
        $baseLocale = (string) $lesson->locale;
        $pages = $this->splitter->split((string) $lesson->content, (int) $this->settings->current()['words_per_page']);
        $this->storePages((int) $lesson->id, $baseLocale, $pages);
        DB::table('library_lessons')->where('id', $lesson->id)->update([
            'word_count' => array_sum(array_column($pages, 'words')),
            'page_count' => count($pages),
            'updated_at' => now(),
        ]);
        $this->search->indexLesson((int) $lesson->id, $baseLocale, (string) $lesson->title, (string) $lesson->summary, (string) $lesson->content);

        $translations = DB::table('library_lesson_translations')->where('lesson_id', $lesson->id)->get();
        foreach ($translations as $translation) {
            $translationPages = $this->splitter->split((string) $translation->content, (int) $this->settings->current()['words_per_page']);
            $this->storePages((int) $lesson->id, (string) $translation->locale, $translationPages);
            DB::table('library_lesson_translations')->where('id', $translation->id)->update([
                'word_count' => array_sum(array_column($translationPages, 'words')),
                'page_count' => count($translationPages),
                'updated_at' => now(),
            ]);
            $this->search->indexLesson((int) $lesson->id, (string) $translation->locale, (string) $translation->title, (string) $translation->summary, (string) $translation->content);
        }
    }

    // ---------------------------------------------------------------- reads ---

    public function findPublishedBook(string $slug): ?object
    {
        return DB::table('library_books')->where('slug', $slug)->where('status', 'published')->first();
    }

    /** @return array<string,mixed> */
    public function localizedBook(object $book, string $locale): array
    {
        $translation = $this->bookTranslation($book, $locale);

        return [
            'id' => (int) $book->id,
            'public_id' => (string) $book->public_id,
            'slug' => (string) $book->slug,
            'locale' => (string) $book->locale,
            'title' => (string) ($translation->title ?? $book->title),
            'summary' => (string) ($translation->summary ?? $book->summary ?? ''),
            'cover_path' => (string) ($translation->cover_path ?? $book->cover_path ?? ''),
            'cover_alt' => (string) ($translation->cover_alt ?? $book->cover_alt ?? ''),
        ];
    }

    public function bookTranslation(object $book, string $locale): ?object
    {
        if ($locale === (string) $book->locale) {
            return null;
        }

        return DB::table('library_book_translations')->where('book_id', $book->id)->where('locale', $locale)->first();
    }

    /** @return list<array<string,mixed>> */
    public function publishedChapters(object $book, string $locale): array
    {
        $rows = DB::table('library_chapters')
            ->where('book_id', $book->id)
            ->where('status', 'published')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $chapterIds = $rows->pluck('id')->all();
        $translations = $chapterIds === []
            ? collect()
            : DB::table('library_chapter_translations')->whereIn('chapter_id', $chapterIds)->get()->keyBy(fn ($row) => $row->chapter_id.'|'.$row->locale);
        $counts = DB::table('library_lessons')
            ->whereIn('chapter_id', $rows->pluck('id')->all())
            ->where('status', 'published')
            ->selectRaw('chapter_id, COUNT(*) as total')
            ->groupBy('chapter_id')
            ->pluck('total', 'chapter_id');

        $chapters = [];
        foreach ($rows as $row) {
            $translation = $translations->get($row->id.'|'.$locale);
            $chapters[] = [
                'id' => (int) $row->id,
                'public_id' => (string) $row->public_id,
                'slug' => (string) $row->slug,
                'title' => (string) ($translation->title ?? $row->title),
                'summary' => (string) ($translation->summary ?? $row->summary ?? ''),
                'lessons' => (int) ($counts[$row->id] ?? 0),
            ];
        }

        return $chapters;
    }

    public function findPublishedChapter(object $book, string $slug): ?object
    {
        return DB::table('library_chapters')
            ->where('book_id', $book->id)
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();
    }

    /** @return array<string,mixed> */
    public function localizedChapter(object $chapter, string $locale): array
    {
        $translation = $locale !== (string) $chapter->locale
            ? DB::table('library_chapter_translations')->where('chapter_id', $chapter->id)->where('locale', $locale)->first()
            : null;

        return [
            'id' => (int) $chapter->id,
            'public_id' => (string) $chapter->public_id,
            'slug' => (string) $chapter->slug,
            'title' => (string) ($translation->title ?? $chapter->title),
            'summary' => (string) ($translation->summary ?? $chapter->summary ?? ''),
        ];
    }

    /** @return list<array<string,mixed>> */
    public function publishedLessons(object $chapter, string $locale): array
    {
        $rows = DB::table('library_lessons')
            ->where('chapter_id', $chapter->id)
            ->where('status', 'published')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $lessonIds = $rows->pluck('id')->all();
        $translations = $lessonIds === []
            ? collect()
            : DB::table('library_lesson_translations')->whereIn('lesson_id', $lessonIds)->get()->keyBy(fn ($row) => $row->lesson_id.'|'.$row->locale);

        $lessons = [];
        foreach ($rows as $row) {
            $translation = $translations->get($row->id.'|'.$locale);
            $lessons[] = [
                'id' => (int) $row->id,
                'public_id' => (string) $row->public_id,
                'slug' => (string) $row->slug,
                'title' => (string) ($translation->title ?? $row->title),
                'summary' => (string) ($translation->summary ?? $row->summary ?? ''),
                'words' => (int) ($translation->word_count ?? $row->word_count),
                'pages' => (int) ($translation->page_count ?? $row->page_count),
            ];
        }

        return $lessons;
    }

    public function findPublishedLesson(object $chapter, string $slug): ?object
    {
        return DB::table('library_lessons')
            ->where('chapter_id', $chapter->id)
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();
    }

    /** @return array<string,mixed> */
    public function localizedLesson(object $lesson, string $locale): array
    {
        $translation = $locale !== (string) $lesson->locale
            ? DB::table('library_lesson_translations')->where('lesson_id', $lesson->id)->where('locale', $locale)->first()
            : null;

        return [
            'id' => (int) $lesson->id,
            'public_id' => (string) $lesson->public_id,
            'slug' => (string) $lesson->slug,
            'locale' => (string) $lesson->locale,
            'title' => (string) ($translation->title ?? $lesson->title),
            'summary' => (string) ($translation->summary ?? $lesson->summary ?? ''),
            'content' => (string) ($translation->content ?? $lesson->content ?? ''),
            'words' => (int) ($translation->word_count ?? $lesson->word_count),
            'pages' => (int) ($translation->page_count ?? $lesson->page_count),
        ];
    }

    /** @return list<object> */
    public function lessonPages(object $lesson, string $locale): array
    {
        $pages = DB::table('library_lesson_pages')
            ->where('lesson_id', $lesson->id)
            ->where('locale', $locale)
            ->orderBy('page_number')
            ->get();

        if ($pages->isEmpty() && $locale !== (string) $lesson->locale) {
            $pages = DB::table('library_lesson_pages')
                ->where('lesson_id', $lesson->id)
                ->where('locale', (string) $lesson->locale)
                ->orderBy('page_number')
                ->get();
        }

        return $pages->all();
    }

    /** @return array{previous:?object,next:?object} */
    public function adjacentLessons(object $chapter, object $lesson): array
    {
        $rows = DB::table('library_lessons')
            ->where('chapter_id', $chapter->id)
            ->where('status', 'published')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'slug'])
            ->values();

        $index = $rows->search(fn ($row) => (int) $row->id === (int) $lesson->id);

        return [
            'previous' => $index !== false && $index > 0 ? $rows[$index - 1] : null,
            'next' => $index !== false && $index < $rows->count() - 1 ? $rows[$index + 1] : null,
        ];
    }

    // --------------------------------------------------------------- helpers ---

    /** @return array<string, array<string,mixed>> */
    private function translations(array $data): array
    {
        $translations = $data['translations'] ?? [];
        if (! is_array($translations)) {
            return [];
        }

        $result = [];
        foreach ($translations as $locale => $translation) {
            if (is_int($locale) && is_array($translation)) {
                $locale = (string) ($translation['locale'] ?? '');
                if ($locale === '') {
                    continue;
                }
            }
            if (! is_string($locale) || ! is_array($translation)) {
                continue;
            }
            $locale = $this->normalizeLocale($locale);
            if (in_array($locale, $this->availableLocales(), true)) {
                $result[$locale] = $translation;
            }
        }

        return $result;
    }

    private function normalizeLocale(string $locale): string
    {
        $locale = str_replace('_', '-', trim($locale));
        if ($locale === '') {
            return $this->defaultLocale();
        }
        $available = $this->availableLocales();

        return in_array($locale, $available, true) ? $locale : $this->defaultLocale();
    }

    private function normalizeStatus(string $status): string
    {
        return in_array($status, ['draft', 'published', 'archived'], true) ? $status : $this->defaultStatus();
    }

    private function defaultStatus(): string
    {
        $settings = $this->settings->current();
        if ((bool) ($settings['auto_publish'] ?? false)) {
            return 'published';
        }

        return in_array((string) ($settings['default_status'] ?? 'draft'), ['draft', 'published', 'archived'], true)
            ? (string) $settings['default_status']
            : 'draft';
    }

    /**
     * Reject text that reached the API as ASCII question marks, which happens
     * when a client sends the payload in a non-UTF-8 encoding. Storing it would
     * silently replace Arabic (and any non-ASCII) text with "????".
     */
    private function guardText(string $value, string $messageKey = 'library::api.text_encoding_invalid'): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (! mb_check_encoding($value, 'UTF-8') || preg_match('/^\?+$/u', $value) === 1) {
            throw new RuntimeException(__($messageKey));
        }

        return $value;
    }

    private function guardOptionalText(mixed $value): ?string
    {
        $text = $this->nullable($value);

        if ($text === null) {
            return null;
        }

        $text = $this->guardText($text);

        return $text === '' ? null : $text;
    }

    /** @param array<string,mixed> $data */
    private function slugSource(array $data, ?object $existing, string $title): string
    {
        $provided = trim((string) ($data['slug'] ?? ''));
        if ($provided !== '') {
            return $provided;
        }

        if ($existing !== null) {
            $slug = trim((string) ($existing->slug ?? ''));
            if ($slug !== '') {
                return $slug;
            }
        }

        return $title;
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** @param array<string,mixed> $payload */
    private function fire(string $event, array $payload): void
    {
        try {
            $this->hooks->doAction('plugin.library.'.$event, $payload);
        } catch (Throwable) {
            // Hooks must never break content writes.
        }
    }
}
