<?php

namespace Modules\ContentApi\Support;

use App\Platform\Core\Media\PlatformMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final readonly class UploadGuard
{
    public function __construct(private Settings $settings)
    {
    }

    /**
     * Validate an uploaded file against a strict profile allow-list.
     *
     * Profiles:
     *  - post_media: images (jpg/jpeg/png/gif/webp), pdf, txt
     *  - product_image: images (jpg/jpeg/png/webp) only
     *
     * @return array{extension:string,mime_type:string,size_bytes:int,width:?int,height:?int,original_filename:string}
     */
    public function validate(UploadedFile $file, string $profile): array
    {
        if (! $file->isValid()) {
            throw new ApiException('upload_invalid', 'The uploaded file is invalid or was not fully uploaded.', 422);
        }

        $maximumKb = (int) ($this->settings->current()['max_upload_kb'] ?? 10240);
        $size = (int) ($file->getSize() ?: 0);
        if ($size <= 0) {
            throw new ApiException('upload_empty', 'The uploaded file is empty.', 422);
        }
        if ($size > $maximumKb * 1024) {
            throw new ApiException('payload_too_large', "The uploaded file exceeds the {$maximumKb} KB limit.", 413);
        }

        $originalName = self::safeOriginalName((string) $file->getClientOriginalName());
        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));

        $images = (array) config('content-api.uploads.images', []);
        $productImages = (array) config('content-api.uploads.product_images', $images);
        $documents = (array) config('content-api.uploads.documents', []);

        $allowed = match ($profile) {
            'product_image' => $productImages,
            'post_media' => array_merge($images, $documents),
            default => [],
        };

        if ($extension === '' || ! array_key_exists($extension, $allowed)) {
            throw new ApiException(
                'unsupported_media_type',
                'Unsupported file type. Allowed: '.implode(', ', array_keys($allowed)).'.',
                415,
                ['allowed_extensions' => array_keys($allowed)],
            );
        }

        $expectedMime = (string) $allowed[$extension];
        $path = $file->getRealPath();
        if ($path === false || ! is_file($path) || ! is_readable($path)) {
            throw new ApiException('upload_invalid', 'The uploaded file could not be read.', 422);
        }

        try {
            $detectedMime = (string) $file->getMimeType();
        } catch (Throwable) {
            $detectedMime = '';
        }

        if ($detectedMime !== $expectedMime) {
            throw new ApiException(
                'unsupported_media_type',
                'The file content does not match its extension.',
                415,
            );
        }

        $width = null;
        $height = null;

        if (str_starts_with($expectedMime, 'image/')) {
            $info = @getimagesize($path);
            if (! is_array($info)) {
                throw new ApiException('invalid_image', 'The uploaded image is not a valid image file.', 422);
            }

            $imageMime = (string) ($info['mime'] ?? '');
            if ($imageMime !== $expectedMime) {
                throw new ApiException('invalid_image', 'The image format does not match its extension.', 422);
            }

            $width = (int) ($info[0] ?? 0);
            $height = (int) ($info[1] ?? 0);
            $maximumDimension = max(100, (int) config('content-api.uploads.maximum_image_dimension', 12000));
            if ($width <= 0 || $height <= 0 || $width > $maximumDimension || $height > $maximumDimension) {
                throw new ApiException('invalid_image', 'The image dimensions are outside the allowed range.', 422);
            }
        } elseif ($expectedMime === 'application/pdf') {
            $handle = @fopen($path, 'rb');
            $header = $handle !== false ? (string) fread($handle, 5) : '';
            if ($handle !== false) {
                fclose($handle);
            }
            if ($header !== '%PDF-') {
                throw new ApiException('invalid_pdf', 'The uploaded file is not a valid PDF document.', 422);
            }
        } elseif ($expectedMime === 'text/plain') {
            $contents = @file_get_contents($path);
            if (! is_string($contents) || str_contains($contents, "\0") || ! mb_check_encoding($contents, 'UTF-8')) {
                throw new ApiException('invalid_text', 'The uploaded text file must be valid UTF-8 text.', 422);
            }
        }

        return [
            'extension' => $extension,
            'mime_type' => $expectedMime,
            'size_bytes' => $size,
            'width' => $width,
            'height' => $height,
            'original_filename' => $originalName,
        ];
    }

    /**
     * @param array{extension:string,mime_type:string,size_bytes:int,width:?int,height:?int,original_filename:string} $meta
     * @return array{path:string,url:string}
     */
    public function storePostFile(UploadedFile $file, array $meta): array
    {
        $name = (string) Str::ulid().'.'.$meta['extension'];
        $path = PlatformMedia::store($file, 'content-api/posts', $name);
        if (! str_starts_with($path, 'media/content-api/posts/')) {
            Storage::disk(PlatformMedia::DISK)->delete($path);
            throw new ApiException('upload_failed', 'The uploaded file could not be stored safely.', 500);
        }

        return [
            'path' => $path,
            'url' => (string) PlatformMedia::url($path),
        ];
    }

    public function deleteOwnedFile(?string $path): bool
    {
        $path = ltrim(str_replace('\\', '/', trim((string) $path)), '/');
        if ($path === '' || str_contains($path, '..') || ! str_starts_with($path, 'media/content-api/')) {
            return false;
        }

        try {
            return (bool) Storage::disk(PlatformMedia::DISK)->delete($path);
        } catch (Throwable) {
            return false;
        }
    }

    private static function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $name) ?? $name;
        $name = ltrim($name, '.');
        $name = trim($name, ".-_ \t\n\r\0\x0B");

        return mb_substr($name !== '' ? $name : 'file', 0, 180, 'UTF-8');
    }
}
