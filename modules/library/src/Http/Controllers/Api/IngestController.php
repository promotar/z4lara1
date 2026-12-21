<?php

namespace Modules\Library\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Library\Services\LibraryService;
use Modules\Library\Services\MediaService;
use Throwable;

final class IngestController extends Controller
{
    public function __construct(
        private readonly LibraryService $library,
        private readonly MediaService $media,
    ) {}

    public function import(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        if (! is_array($payload['book'] ?? null)) {
            return response()->json(['ok' => false, 'message' => __('library::api.validation_failed')], 422);
        }

        $chaptersCount = 0;
        $lessonsCount = 0;

        try {
            DB::transaction(function () use ($payload, &$chaptersCount, &$lessonsCount): void {
                $book = $this->library->upsertBook((array) $payload['book']);

                foreach ((array) ($payload['chapters'] ?? []) as $chapterData) {
                    if (! is_array($chapterData)) {
                        continue;
                    }
                    $chapter = $this->library->upsertChapter($book, $chapterData);
                    $chaptersCount++;

                    foreach ((array) ($chapterData['lessons'] ?? []) as $lessonData) {
                        if (! is_array($lessonData)) {
                            continue;
                        }
                        $this->library->upsertLesson($chapter, $lessonData);
                        $lessonsCount++;
                    }
                }
            });
        } catch (Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => __('library::api.import_completed'),
            'chapters' => $chaptersCount,
            'lessons' => $lessonsCount,
        ]);
    }

    public function upsertBook(Request $request): JsonResponse
    {
        try {
            $book = $this->library->upsertBook($request->json()->all());
        } catch (Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => __('library::api.updated'), 'book' => $book]);
    }

    public function upsertChapter(Request $request, string $book): JsonResponse
    {
        $bookRow = DB::table('library_books')->where('slug', $book)->first();
        if ($bookRow === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        try {
            $chapter = $this->library->upsertChapter($bookRow, $request->json()->all());
        } catch (Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => __('library::api.updated'), 'chapter' => $chapter]);
    }

    public function upsertLesson(Request $request, string $chapter): JsonResponse
    {
        $chapterRow = DB::table('library_chapters')->where('public_id', $chapter)->first();
        if ($chapterRow === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        try {
            $lesson = $this->library->upsertLesson($chapterRow, $request->json()->all());
        } catch (Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => __('library::api.updated'), 'lesson' => $lesson]);
    }

    public function cover(Request $request, string $book): JsonResponse
    {
        $bookRow = DB::table('library_books')->where('slug', $book)->first();
        if ($bookRow === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        $request->validate([
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'alt' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $media = $this->media->store(
                $request->file('file'),
                'cover',
                $bookRow,
                null,
                (string) $bookRow->locale,
                (string) $request->input('alt', ''),
            );
            DB::table('library_books')->where('id', $bookRow->id)->update([
                'cover_path' => $media->path,
                'cover_alt' => $request->input('alt') ?: null,
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => __('library::api.updated'),
            'media' => ['public_id' => $media->public_id, 'path' => $media->path, 'url' => $this->media->url($media)],
        ]);
    }

    public function images(Request $request, string $lesson): JsonResponse
    {
        $lessonRow = DB::table('library_lessons')->where('public_id', $lesson)->first();
        if ($lessonRow === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        $request->validate([
            'images' => ['required', 'array', 'min:1'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'alt' => ['nullable', 'array'],
            'alt.*' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'array'],
            'caption.*' => ['nullable', 'string'],
        ]);

        $locale = (string) ($request->input('locale') ?: $lessonRow->locale);
        $created = [];

        try {
            foreach ((array) $request->file('images') as $index => $file) {
                $media = $this->media->store(
                    $file,
                    'content',
                    null,
                    $lessonRow,
                    $locale,
                    (string) ($request->input('alt.'.$index) ?? ''),
                    (string) ($request->input('caption.'.$index) ?? ''),
                );
                $created[] = ['public_id' => $media->public_id, 'path' => $media->path, 'url' => $this->media->url($media)];
            }
        } catch (Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => __('library::api.created'), 'media' => $created]);
    }
}
