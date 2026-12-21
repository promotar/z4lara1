<?php

namespace Modules\Library\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Platform\Core\Localization\PlatformLocale;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Modules\Library\Services\LibraryService;
use Modules\Library\Services\SearchService;
use Modules\Library\Support\Settings;

final class PublicController extends Controller
{
    public function __construct(
        private readonly LibraryService $library,
        private readonly SearchService $search,
        private readonly Settings $settings,
        private readonly PlatformLocale $platformLocale,
    ) {}

    public function index(Request $request): View
    {
        $locale = $this->platformLocale->current();
        $perPage = max(1, (int) ($this->settings->current()['books_per_page'] ?? 12));
        $page = max(1, (int) $request->query('page', 1));

        $query = \Illuminate\Support\Facades\DB::table('library_books')
            ->where('status', 'published')
            ->orderBy('sort_order')
            ->orderBy('title');

        $total = (clone $query)->count();
        $rows = $query->forPage($page, $perPage)->get();

        $books = $rows->map(fn ($book) => $this->library->localizedBook($book, $locale))->all();

        $paginator = new LengthAwarePaginator($books, $total, $perPage, $page, [
            'path' => route('library.index'),
        ]);

        return view('library::front.index', [
            'books' => $paginator,
            'locale' => $locale,
            'locales' => $this->library->availableLocales(),
            'showSummaries' => (bool) ($this->settings->current()['show_summaries'] ?? true),
        ]);
    }

    public function book(Request $request, string $book): View
    {
        $locale = $this->platformLocale->current();
        $row = $this->library->findPublishedBook($book);
        abort_if($row === null, 404);

        return view('library::front.book', [
            'book' => $this->library->localizedBook($row, $locale),
            'chapters' => $this->library->publishedChapters($row, $locale),
            'locale' => $locale,
            'locales' => $this->library->availableLocales(),
        ]);
    }

    public function chapter(Request $request, string $book, string $chapter): View
    {
        $locale = $this->platformLocale->current();
        $bookRow = $this->library->findPublishedBook($book);
        abort_if($bookRow === null, 404);
        $chapterRow = $this->library->findPublishedChapter($bookRow, $chapter);
        abort_if($chapterRow === null, 404);

        return view('library::front.chapter', [
            'book' => $this->library->localizedBook($bookRow, $locale),
            'chapter' => $this->library->localizedChapter($chapterRow, $locale),
            'lessons' => $this->library->publishedLessons($chapterRow, $locale),
            'locale' => $locale,
            'locales' => $this->library->availableLocales(),
        ]);
    }

    public function lesson(Request $request, string $book, string $chapter, string $lesson): View
    {
        $locale = $this->platformLocale->current();
        $bookRow = $this->library->findPublishedBook($book);
        abort_if($bookRow === null, 404);
        $chapterRow = $this->library->findPublishedChapter($bookRow, $chapter);
        abort_if($chapterRow === null, 404);
        $lessonRow = $this->library->findPublishedLesson($chapterRow, $lesson);
        abort_if($lessonRow === null, 404);

        $localized = $this->library->localizedLesson($lessonRow, $locale);
        $pages = $this->library->lessonPages($lessonRow, $locale);
        if ($pages === []) {
            $pages = [(object) [
                'page_number' => 1,
                'content' => $localized['content'],
                'word_count' => $localized['words'],
            ]];
        }

        $total = count($pages);
        $current = max(1, min($total, (int) $request->query('page', 1)));
        $pageRow = $pages[$current - 1];
        $adjacent = $this->library->adjacentLessons($chapterRow, $lessonRow);

        return view('library::front.lesson', [
            'book' => $this->library->localizedBook($bookRow, $locale),
            'chapter' => $this->library->localizedChapter($chapterRow, $locale),
            'lesson' => $localized,
            'pages' => $pages,
            'currentPage' => $current,
            'pageCount' => $total,
            'pageContent' => (string) $pageRow->content,
            'previousLesson' => $adjacent['previous'],
            'nextLesson' => $adjacent['next'],
            'locale' => $locale,
            'locales' => $this->library->availableLocales(),
        ]);
    }

    public function search(Request $request): View
    {
        $locale = $this->platformLocale->current();
        $available = $this->library->availableLocales();
        $query = trim((string) $request->query('q', ''));
        $mode = (string) $request->query('mode', 'any');
        $mode = in_array($mode, ['any', 'all', 'phrase', 'near', 'prefix', 'exact'], true) ? $mode : 'any';

        $fields = (array) $request->query('fields', ['title', 'content']);
        $fields = array_values(array_intersect($fields, ['title', 'content', 'image']));
        if ($fields === []) {
            $fields = ['title', 'content'];
        }

        $localeParam = (string) $request->query('locale', $locale);
        if ($localeParam !== 'all' && ! in_array($localeParam, $available, true)) {
            $localeParam = $locale;
        }
        $locales = $localeParam === 'all' ? $available : [$localeParam];

        $settings = $this->settings->current();
        $tooShort = $query !== '' && mb_strlen($query, 'UTF-8') < (int) ($settings['min_query_length'] ?? 2);

        $results = $query === '' || $tooShort
            ? null
            : $this->search->query([
                'q' => $query,
                'mode' => $mode,
                'fields' => $fields,
                'locales' => $locales,
                'book' => (string) $request->query('book', ''),
                'chapter' => (string) $request->query('chapter', ''),
                'limit' => (int) ($settings['results_per_page'] ?? 20),
                'page' => max(1, (int) $request->query('page', 1)),
                'published' => true,
                'default_locale' => $this->library->defaultLocale(),
                'near_distance' => (int) ($settings['near_distance'] ?? 3),
                'prefix_enabled' => (bool) ($settings['enable_prefix'] ?? true),
                'near_enabled' => (bool) ($settings['enable_near'] ?? true),
            ]);

        return view('library::front.search', [
            'results' => $results,
            'query' => $query,
            'mode' => $mode,
            'fields' => $fields,
            'locale' => $locale,
            'localeParam' => $localeParam,
            'locales' => $available,
            'tooShort' => $tooShort,
        ]);
    }
}
