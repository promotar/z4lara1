<?php

namespace Modules\Library\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Library\Support\Settings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MediaController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function show(Request $request, string $path): BinaryFileResponse
    {
        $path = ltrim($path, '/');
        if (
            $path === ''
            || str_contains($path, '..')
            || preg_match('/^[A-Za-z0-9._\/-]+$/', $path) !== 1
        ) {
            abort(404);
        }

        $disk = Storage::disk('local');
        $base = trim((string) config('library.media.path', 'media/library'), '/');
        $root = realpath($disk->path($base));
        $absolute = realpath($disk->path($base.'/'.$path));

        if (
            $root === false
            || $absolute === false
            || ! str_starts_with($absolute, $root.DIRECTORY_SEPARATOR)
            || ! is_file($absolute)
        ) {
            abort(404);
        }

        $headers = ['Cache-Control' => 'public, max-age=86400'];
        if ($this->settings->requireKeyForRead()) {
            $headers['Cache-Control'] = 'private, max-age=0, no-store';
        }

        return response()->file($absolute, $headers);
    }
}
