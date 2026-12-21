<?php

namespace Modules\Library\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class MediaService
{
    public function __construct(private readonly SearchService $search) {}

    public function store(
        UploadedFile $file,
        string $kind,
        ?object $book = null,
        ?object $lesson = null,
        ?string $locale = null,
        ?string $alt = null,
        ?string $caption = null,
    ): object {
        $maxKb = (int) config('library.media.max_kb', 4096);
        if ($file->getSize() > $maxKb * 1024) {
            throw new RuntimeException(__('library::api.media_too_large'));
        }

        $mime = (string) $file->getMimeType();
        $allowed = (array) config('library.media.mimes', []);
        if ($mime === '' || ! in_array($mime, $allowed, true)) {
            throw new RuntimeException(__('library::api.media_invalid'));
        }

        $extension = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension()));
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $extension = 'jpg';
        }

        $relative = trim($kind, '/').'/'.date('Y/m').'/'.Str::uuid().'.'.$extension;
        $base = trim((string) config('library.media.path', 'media/library'), '/');
        $stored = Storage::disk('local')->put($base.'/'.$relative, (string) file_get_contents((string) $file->getRealPath()));
        if (! $stored) {
            throw new RuntimeException(__('library::api.storage_failed'));
        }

        $id = DB::table('library_media')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'book_id' => $book?->id,
            'lesson_id' => $lesson?->id,
            'locale' => $locale,
            'kind' => $kind,
            'path' => $relative,
            'alt' => $this->nullable($alt),
            'caption' => $this->nullable($caption),
            'filename' => mb_substr((string) $file->getClientOriginalName(), 0, 255),
            'mime' => $mime,
            'size' => (int) $file->getSize(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $media = DB::table('library_media')->where('id', $id)->first();
        $this->search->indexMedia($media);

        return $media;
    }

    public function url(object $media): string
    {
        return self::urlForPath((string) $media->path);
    }

    public static function urlForPath(string $path): string
    {
        return route('library.media', ['path' => ltrim($path, '/')]);
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
