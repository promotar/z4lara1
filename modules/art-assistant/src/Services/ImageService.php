<?php

namespace Modules\ArtAssistant\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ImageService
{
    /**
     * @return array{original_path:string,width:int,height:int,mime:string,name:string}
     */
    public function storeOriginal(UploadedFile $file, string $directory): array
    {
        $mime = (string) $file->getMimeType();
        $allowed = (array) config('art-assistant.upload.mimes', []);
        if (! in_array($mime, $allowed, true)) {
            throw new RuntimeException(__('art-assistant::chat.invalid_image'));
        }

        $maxKb = (int) config('art-assistant.upload.max_kb', 20480);
        if ($file->getSize() > $maxKb * 1024) {
            throw new RuntimeException(__('art-assistant::chat.image_too_large'));
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new RuntimeException(__('art-assistant::chat.invalid_image'));
        }

        $width = imagesx($image);
        $height = imagesy($image);
        imagedestroy($image);

        $maxPixels = (int) config('art-assistant.upload.max_pixels', 60000000);
        if ($width * $height > $maxPixels) {
            throw new RuntimeException(__('art-assistant::chat.image_too_large'));
        }

        $extension = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $path = trim($directory, '/').'/original.'.$extension;
        Storage::disk('local')->put($path, $bytes);

        return [
            'original_path' => $path,
            'width' => $width,
            'height' => $height,
            'mime' => $mime,
            'name' => $file->getClientOriginalName(),
        ];
    }

    /**
     * @param  array{x:float|int,y:float|int,w:float|int,h:float|int}  $box
     * @return array{display_path:string,thumb_path:string,width:int,height:int,box:array<string,float>}
     */
    public function crop(string $originalPath, array $box, string $directory): array
    {
        $absolute = Storage::disk('local')->path($originalPath);
        $bytes = (string) file_get_contents($absolute);
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new RuntimeException(__('art-assistant::chat.invalid_image'));
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        $x = max(0.0, min(95.0, (float) ($box['x'] ?? 0)));
        $y = max(0.0, min(95.0, (float) ($box['y'] ?? 0)));
        $w = max(5.0, min(100.0 - $x, (float) ($box['w'] ?? 100)));
        $h = max(5.0, min(100.0 - $y, (float) ($box['h'] ?? 100)));

        $cropX = (int) round($sourceWidth * $x / 100);
        $cropY = (int) round($sourceHeight * $y / 100);
        $cropW = max(1, (int) round($sourceWidth * $w / 100));
        $cropH = max(1, (int) round($sourceHeight * $h / 100));

        $cropped = imagecrop($source, ['x' => $cropX, 'y' => $cropY, 'width' => $cropW, 'height' => $cropH]);
        imagedestroy($source);

        if ($cropped === false) {
            throw new RuntimeException(__('art-assistant::chat.crop_failed'));
        }

        $display = $this->resizeToMax($cropped, (int) config('art-assistant.image.display_max_px', 2000));
        $thumb = $this->resizeToMax($cropped, (int) config('art-assistant.image.thumb_max_px', 600));
        imagedestroy($cropped);

        $displayPath = trim($directory, '/').'/display.jpg';
        $thumbPath = trim($directory, '/').'/thumb.jpg';

        $this->saveJpeg($display, Storage::disk('local')->path($displayPath));
        $this->saveJpeg($thumb, Storage::disk('local')->path($thumbPath));

        $width = imagesx($display);
        $height = imagesy($display);
        imagedestroy($display);
        imagedestroy($thumb);

        return [
            'display_path' => $displayPath,
            'thumb_path' => $thumbPath,
            'width' => $width,
            'height' => $height,
            'box' => ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h],
        ];
    }

    public function dataUrl(string $path, int $maxPx = 1400): string
    {
        $absolute = Storage::disk('local')->path($path);
        $bytes = (string) file_get_contents($absolute);
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new RuntimeException(__('art-assistant::chat.invalid_image'));
        }

        $resized = $this->resizeToMax($image, $maxPx);
        imagedestroy($image);

        ob_start();
        imagejpeg($resized, null, 82);
        $jpeg = (string) ob_get_clean();
        imagedestroy($resized);

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    private function resizeToMax(\GdImage $image, int $max): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest <= $max) {
            $copy = imagecreatetruecolor($width, $height);
            imagecopy($copy, $image, 0, 0, 0, 0, $width, $height);

            return $copy;
        }

        $ratio = $max / $longest;
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $resized;
    }

    private function saveJpeg(\GdImage $image, string $absolutePath): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
        imagejpeg($canvas, $absolutePath, (int) config('art-assistant.image.quality', 88));
        imagedestroy($canvas);
    }
}
