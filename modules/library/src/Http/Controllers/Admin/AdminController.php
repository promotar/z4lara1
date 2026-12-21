<?php

namespace Modules\Library\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Library\Services\LibraryService;
use Modules\Library\Services\MediaService;
use Modules\Library\Support\Settings;

final class AdminController extends Controller
{
    public function __construct(
        private readonly Settings $settings,
        private readonly LibraryService $library,
        private readonly MediaService $media,
    ) {}

    public function docs(): View
    {
        $path = dirname(__DIR__, 4).'/docs/api.md';
        $content = is_file($path) ? (string) file_get_contents($path) : '';

        return view('library::admin.docs', ['content' => $content]);
    }

    public function index(): View
    {
        $stats = [
            'books' => DB::table('library_books')->count(),
            'chapters' => DB::table('library_chapters')->count(),
            'lessons' => DB::table('library_lessons')->count(),
            'pages' => DB::table('library_lesson_pages')->count(),
        ];

        return view('library::admin.dashboard', [
            'settings' => $this->settings->current(),
            'stats' => $stats,
            'keyPrefix' => $this->settings->keyPrefix(),
            'hasKey' => $this->settings->hasKey(),
            'freshKey' => session('library_api_key'),
            'locales' => $this->library->availableLocales(),
            'defaultLocale' => $this->library->defaultLocale(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'api_enabled' => ['nullable', 'boolean'],
            'require_key_for_read' => ['nullable', 'boolean'],
            'auto_publish' => ['nullable', 'boolean'],
            'enable_prefix' => ['nullable', 'boolean'],
            'enable_near' => ['nullable', 'boolean'],
            'show_summaries' => ['nullable', 'boolean'],
            'words_per_page' => ['required', 'integer', 'min:50', 'max:2000'],
            'results_per_page' => ['required', 'integer', 'min:1', 'max:100'],
            'min_query_length' => ['required', 'integer', 'min:1', 'max:20'],
            'near_distance' => ['required', 'integer', 'min:1', 'max:20'],
            'books_per_page' => ['required', 'integer', 'min:1', 'max:60'],
            'default_status' => ['required', 'in:draft,published,archived'],
        ]);

        foreach (['api_enabled', 'require_key_for_read', 'auto_publish', 'enable_prefix', 'enable_near', 'show_summaries'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        $this->settings->update($data);

        return back()->with('status', __('library::admin.settings_saved'));
    }

    public function generateKey(): RedirectResponse
    {
        $key = $this->settings->generateKey();

        return back()->with('library_api_key', $key)->with('status', __('library::admin.api_key_generated'));
    }

    public function disableApi(): RedirectResponse
    {
        $this->settings->disableApi();

        return back()->with('status', __('library::admin.api_key_disabled'));
    }

    public function reindex(): RedirectResponse
    {
        $this->library->reindexAll();

        return back()->with('status', __('library::admin.reindexed'));
    }

    public function books(): View
    {
        $books = DB::table('library_books')->orderBy('sort_order')->orderBy('title')->get();
        $chapterCounts = DB::table('library_chapters')->selectRaw('book_id, COUNT(*) as total')->groupBy('book_id')->pluck('total', 'book_id');
        $lessonCounts = DB::table('library_lessons as l')
            ->join('library_chapters as c', 'c.id', '=', 'l.chapter_id')
            ->selectRaw('c.book_id, COUNT(*) as total')
            ->groupBy('c.book_id')
            ->pluck('total', 'book_id');

        return view('library::admin.books.index', [
            'books' => $books,
            'chapterCounts' => $chapterCounts,
            'lessonCounts' => $lessonCounts,
        ]);
    }

    public function createBook(): View
    {
        return view('library::admin.books.form', [
            'book' => null,
            'baseLocale' => $this->library->defaultLocale(),
        ]);
    }

    public function storeBook(Request $request): RedirectResponse
    {
        $data = $this->validateBook($request);
        $data['locale'] = $this->library->defaultLocale();
        $book = $this->library->upsertBook($data);
        $this->handleCover($request, $book);
        event('seo.content.saved', [$request, 'library_book', (int) $book->id, (string) $book->locale]);

        return redirect()->route('admin.plugins.library.books.show', $book->public_id)->with('status', __('library::admin.created'));
    }

    public function editBook(string $book): View
    {
        $row = $this->findBook($book);

        return view('library::admin.books.form', [
            'book' => $row,
            'baseLocale' => (string) $row->locale,
        ]);
    }

    public function updateBook(Request $request, string $book): RedirectResponse
    {
        $row = $this->findBook($book);
        $data = $this->validateBook($request);
        $data['id'] = (int) $row->id;
        $data['locale'] = (string) $row->locale;
        $updated = $this->library->upsertBook($data);
        $this->handleCover($request, $updated);
        event('seo.content.saved', [$request, 'library_book', (int) $updated->id, (string) $updated->locale]);

        return redirect()->route('admin.plugins.library.books.show', $updated->public_id)->with('status', __('library::admin.updated'));
    }

    public function showBook(string $book): View
    {
        $row = $this->findBook($book);
        $chapters = DB::table('library_chapters')->where('book_id', $row->id)->orderBy('sort_order')->orderBy('id')->get();
        $counts = $chapters->isEmpty() ? collect() : DB::table('library_lessons')
            ->whereIn('chapter_id', $chapters->pluck('id')->all())
            ->selectRaw('chapter_id, COUNT(*) as total')
            ->groupBy('chapter_id')
            ->pluck('total', 'chapter_id');

        return view('library::admin.books.show', [
            'book' => $row,
            'chapters' => $chapters,
            'lessonCounts' => $counts,
        ]);
    }

    public function createChapter(string $book): View
    {
        return view('library::admin.chapters.form', [
            'book' => $this->findBook($book),
            'chapter' => null,
        ]);
    }

    public function storeChapter(Request $request, string $book): RedirectResponse
    {
        $row = $this->findBook($book);
        $data = $this->validateChapter($request);
        $chapter = $this->library->upsertChapter($row, $data);

        return redirect()->route('admin.plugins.library.chapters.show', $chapter->public_id)->with('status', __('library::admin.created'));
    }

    public function editChapter(string $chapter): View
    {
        $row = $this->findChapter($chapter);

        return view('library::admin.chapters.form', [
            'book' => $this->findBookById((int) $row->book_id),
            'chapter' => $row,
        ]);
    }

    public function updateChapter(Request $request, string $chapter): RedirectResponse
    {
        $row = $this->findChapter($chapter);
        $book = $this->findBookById((int) $row->book_id);
        $data = $this->validateChapter($request);
        $data['id'] = (int) $row->id;
        $updated = $this->library->upsertChapter($book, $data);

        return redirect()->route('admin.plugins.library.chapters.show', $updated->public_id)->with('status', __('library::admin.updated'));
    }

    public function showChapter(string $chapter): View
    {
        $row = $this->findChapter($chapter);
        $lessons = DB::table('library_lessons')->where('chapter_id', $row->id)->orderBy('sort_order')->orderBy('id')->get();

        return view('library::admin.chapters.show', [
            'chapter' => $row,
            'book' => $this->findBookById((int) $row->book_id),
            'lessons' => $lessons,
        ]);
    }

    public function createLesson(string $chapter): View
    {
        $chapterRow = $this->findChapter($chapter);

        return view('library::admin.lessons.form', [
            'chapter' => $chapterRow,
            'book' => $this->findBookById((int) $chapterRow->book_id),
            'lesson' => null,
        ]);
    }

    public function storeLesson(Request $request, string $chapter): RedirectResponse
    {
        $row = $this->findChapter($chapter);
        $data = $this->validateLesson($request);
        $lesson = $this->library->upsertLesson($row, $data);

        return redirect()->route('admin.plugins.library.lessons.edit', $lesson->public_id)->with('status', __('library::admin.created'));
    }

    public function editLesson(string $lesson): View
    {
        $row = $this->findLesson($lesson);
        $chapterRow = $this->findChapterById((int) $row->chapter_id);

        return view('library::admin.lessons.form', [
            'chapter' => $chapterRow,
            'book' => $this->findBookById((int) $chapterRow->book_id),
            'lesson' => $row,
        ]);
    }

    public function updateLesson(Request $request, string $lesson): RedirectResponse
    {
        $row = $this->findLesson($lesson);
        $chapter = $this->findChapterById((int) $row->chapter_id);
        $data = $this->validateLesson($request);
        $data['id'] = (int) $row->id;
        $updated = $this->library->upsertLesson($chapter, $data);

        return redirect()->route('admin.plugins.library.lessons.edit', $updated->public_id)->with('status', __('library::admin.updated'));
    }

    /** @return array<string,mixed> */
    private function validateBook(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:160'],
            'summary' => ['nullable', 'string'],
            'status' => ['required', 'in:draft,published,archived'],
            'sort_order' => ['nullable', 'integer'],
            'cover_alt' => ['nullable', 'string', 'max:255'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
        ]);
    }

    /** @return array<string,mixed> */
    private function validateChapter(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:160'],
            'summary' => ['nullable', 'string'],
            'status' => ['required', 'in:draft,published,archived'],
            'sort_order' => ['nullable', 'integer'],
        ]);
    }

    /** @return array<string,mixed> */
    private function validateLesson(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:160'],
            'summary' => ['nullable', 'string'],
            'content_html' => ['nullable', 'string'],
            'status' => ['required', 'in:draft,published,archived'],
            'sort_order' => ['nullable', 'integer'],
        ]);
    }

    private function handleCover(Request $request, object $book): void
    {
        if (! $request->hasFile('cover')) {
            return;
        }

        $media = $this->media->store(
            $request->file('cover'),
            'cover',
            $book,
            null,
            (string) $book->locale,
            (string) $request->input('cover_alt', ''),
        );

        DB::table('library_books')->where('id', $book->id)->update([
            'cover_path' => $media->path,
            'cover_alt' => $request->input('cover_alt') ?: null,
            'updated_at' => now(),
        ]);
    }

    private function findBook(string $publicId): object
    {
        $row = DB::table('library_books')->where('public_id', $publicId)->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function findBookById(int $id): object
    {
        $row = DB::table('library_books')->where('id', $id)->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function findChapter(string $publicId): object
    {
        $row = DB::table('library_chapters')->where('public_id', $publicId)->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function findChapterById(int $id): object
    {
        $row = DB::table('library_chapters')->where('id', $id)->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function findLesson(string $publicId): object
    {
        $row = DB::table('library_lessons')->where('public_id', $publicId)->first();
        abort_if($row === null, 404);

        return $row;
    }
}
