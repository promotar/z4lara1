<?php

namespace Modules\Library\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Library\Services\LibraryService;
use Modules\Library\Services\SearchService;
use Modules\Library\Support\Settings;

final class QueryController extends Controller
{
    public function __construct(
        private readonly LibraryService $library,
        private readonly SearchService $search,
        private readonly Settings $settings,
    ) {}

    public function books(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $perPage = max(1, min(100, (int) $request->query('limit', 20)));
        $page = max(1, (int) $request->query('page', 1));

        $query = DB::table('library_books')->where('status', 'published')->orderBy('sort_order')->orderBy('title');
        $total = (clone $query)->count();
        $rows = $query->forPage($page, $perPage)->get();

        $books = $rows->map(fn ($book) => $this->library->localizedBook($book, $locale))->all();

        return response()->json([
            'ok' => true,
            'locale' => $locale,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'books' => $books,
        ]);
    }

    public function book(Request $request, string $book): JsonResponse
    {
        $locale = $this->locale($request);
        $row = $this->library->findPublishedBook($book);
        if ($row === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        return response()->json([
            'ok' => true,
            'locale' => $locale,
            'book' => $this->library->localizedBook($row, $locale),
            'chapters' => $this->library->publishedChapters($row, $locale),
        ]);
    }

    public function chapter(Request $request, string $book, string $chapter): JsonResponse
    {
        $locale = $this->locale($request);
        $bookRow = $this->library->findPublishedBook($book);
        if ($bookRow === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }
        $chapterRow = $this->library->findPublishedChapter($bookRow, $chapter);
        if ($chapterRow === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        return response()->json([
            'ok' => true,
            'locale' => $locale,
            'book' => $this->library->localizedBook($bookRow, $locale),
            'chapter' => $this->library->localizedChapter($chapterRow, $locale),
            'lessons' => $this->library->publishedLessons($chapterRow, $locale),
        ]);
    }

    public function lesson(Request $request, string $lesson): JsonResponse
    {
        $locale = $this->locale($request);
        $row = DB::table('library_lessons as l')
            ->join('library_chapters as c', 'c.id', '=', 'l.chapter_id')
            ->join('library_books as b', 'b.id', '=', 'c.book_id')
            ->where('l.public_id', $lesson)
            ->where('l.status', 'published')
            ->where('c.status', 'published')
            ->where('b.status', 'published')
            ->first(['l.*', 'c.public_id as chapter_public_id', 'b.public_id as book_public_id', 'b.slug as book_slug', 'b.status as book_status']);

        if ($row === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        $chapterRow = DB::table('library_chapters')->where('public_id', $row->chapter_public_id)->first();
        $bookRow = DB::table('library_books')->where('public_id', $row->book_public_id)->first();
        $pages = $this->library->lessonPages($row, $locale);

        return response()->json([
            'ok' => true,
            'locale' => $locale,
            'book' => $bookRow ? $this->library->localizedBook($bookRow, $locale) : null,
            'chapter' => $chapterRow ? $this->library->localizedChapter($chapterRow, $locale) : null,
            'lesson' => $this->library->localizedLesson($row, $locale),
            'pages' => array_map(static fn ($page) => [
                'page_number' => (int) $page->page_number,
                'content' => (string) $page->content,
                'words' => (int) $page->word_count,
            ], $pages),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $available = $this->library->availableLocales();
        $defaultLocale = $this->library->defaultLocale();
        $localeParam = (string) $request->query('locale', $defaultLocale);
        if ($localeParam !== 'all' && ! in_array($localeParam, $available, true)) {
            $localeParam = $defaultLocale;
        }
        $locales = $localeParam === 'all' ? $available : [$localeParam];

        $q = trim((string) $request->query('q', ''));
        $settings = $this->settings->current();
        if ($q === '' || mb_strlen($q, 'UTF-8') < (int) ($settings['min_query_length'] ?? 2)) {
            return response()->json(['ok' => false, 'message' => __('library::api.query_too_short')], 422);
        }

        $mode = (string) $request->query('mode', 'any');
        $mode = in_array($mode, ['any', 'all', 'phrase', 'near', 'prefix', 'exact'], true) ? $mode : 'any';

        $fields = (array) $request->query('fields', ['title', 'content']);
        $fields = array_values(array_intersect($fields, ['title', 'content', 'image']));
        if ($fields === []) {
            $fields = ['title', 'content'];
        }

        $results = $this->search->query([
            'q' => $q,
            'mode' => $mode,
            'fields' => $fields,
            'locales' => $locales,
            'book' => (string) $request->query('book', ''),
            'chapter' => (string) $request->query('chapter', ''),
            'lesson' => (string) $request->query('lesson', ''),
            'limit' => (int) $request->query('limit', $settings['results_per_page'] ?? 20),
            'page' => max(1, (int) $request->query('page', 1)),
            'published' => true,
            'default_locale' => $defaultLocale,
            'near_distance' => (int) ($settings['near_distance'] ?? 3),
            'prefix_enabled' => (bool) ($settings['enable_prefix'] ?? true),
            'near_enabled' => (bool) ($settings['enable_near'] ?? true),
        ]);

        return response()->json(['ok' => true] + $results);
    }

    private function locale(Request $request): string
    {
        $available = $this->library->availableLocales();
        $locale = (string) $request->query('locale', $this->library->defaultLocale());

        return in_array($locale, $available, true) ? $locale : $this->library->defaultLocale();
    }
}
