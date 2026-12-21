<?php

namespace App\Platform\Core\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PlatformMedia
{
    public const DISK = 'public';
    public const PRIVATE_DISK = 'local';
    public const ROOT = 'media';
    public const URL_BASE = '/storage';

    public static function publicDirectory(string $scope = ''): string
    {
        return self::directory($scope);
    }

    public static function privateDirectory(string $scope = ''): string
    {
        return self::directory($scope);
    }

    public static function directory(string $scope = ''): string
    {
        $scope = trim(str_replace('\\', '/', $scope), '/');

        return $scope === '' ? self::ROOT : self::ROOT.'/'.$scope;
    }

    public static function store(UploadedFile $file, string $scope = '', ?string $name = null, string $disk = self::DISK): string
    {
        $directory = self::directory($scope);
        $path = $name !== null
            ? $file->storeAs($directory, $name, $disk)
            : $file->store($directory, $disk);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The media file could not be stored.');
        }

        return ltrim($path, '/');
    }

    public static function put(string $path, mixed $contents, string $disk = self::DISK): bool
    {
        return Storage::disk($disk)->put(self::normalizePath($path), $contents);
    }

    public static function normalizePath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');

        if ($path === self::ROOT || str_starts_with($path, self::ROOT.'/')) {
            return $path;
        }

        return self::ROOT.'/'.$path;
    }

    public static function url(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $path) === 1) {
            $parsedPath = parse_url($path, PHP_URL_PATH);

            if (is_string($parsedPath) && str_starts_with($parsedPath, self::URL_BASE.'/')) {
                $query = parse_url($path, PHP_URL_QUERY);

                return $parsedPath.(is_string($query) && $query !== '' ? '?'.$query : '');
            }

            return $path;
        }

        if (str_starts_with($path, '/')) {
            return $path;
        }

        return self::URL_BASE.'/'.ltrim($path, '/');
    }

    public static function pathFromUrl(?string $url): ?string
    {
        $path = rawurldecode((string) (parse_url(trim((string) $url), PHP_URL_PATH) ?: ''));

        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, self::URL_BASE.'/')) {
            $path = substr($path, strlen(self::URL_BASE) + 1);
        }

        return ltrim($path, '/');
    }

    public static function exists(string $path, string $disk = self::DISK): bool
    {
        return Storage::disk($disk)->exists(self::normalizePath($path));
    }

    /** @return list<string> */
    public static function files(string $scope = ''): array
    {
        $directory = self::directory($scope);

        return collect(Storage::disk(self::DISK)->allFiles($directory))
            ->unique()
            ->values()
            ->all();
    }
}
