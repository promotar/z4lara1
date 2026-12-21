<?php

namespace Modules\ArtAssistant\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Thin bridge to the Exhibitions artwork lifecycle. The assistant never writes
 * exhibition tables directly; it uses the canonical services so state history,
 * audit trails and media derivatives stay intact.
 */
final class DraftService
{
    /** @return object */
    public function create(int $coreUserId, string $draftKey, string $title): object
    {
        return $this->artworks()->save($coreUserId, ['title' => $title], $draftKey);
    }

    /** @param array<string,mixed> $payload */
    public function save(int $coreUserId, string $draftKey, string $publicId, array $payload, ?int $lockVersion = null): object
    {
        return $this->artworks()->save($coreUserId, $payload, $draftKey, $publicId, $lockVersion);
    }

    public function submit(int $coreUserId, string $publicId): object
    {
        return $this->artworks()->submit($coreUserId, $publicId);
    }

    /** @return object */
    public function uploadFrontImage(int $coreUserId, string $publicId, string $localPath, ?string $replacePublicId = null): object
    {
        if (! class_exists(\Modules\Exhibition\Application\Media\ArtworkMediaService::class)) {
            throw new RuntimeException('The exhibitions media service is not available.');
        }

        $absolute = Storage::disk('local')->path($localPath);
        if (! is_file($absolute)) {
            throw new RuntimeException('The cropped artwork image was not found.');
        }

        $file = new UploadedFile($absolute, 'artwork-front.jpg', 'image/jpeg', null, true);

        return app(\Modules\Exhibition\Application\Media\ArtworkMediaService::class)
            ->upload($coreUserId, $publicId, $file, 'front', $replacePublicId);
    }

    /** @param array<string,mixed> $values */
    public function saveTranslation(int $artworkId, int $actorId, string $locale, array $values): void
    {
        $allowed = [
            'title', 'short_description', 'detailed_description', 'artwork_story', 'inspiration_source',
            'care_instructions', 'seo_title', 'meta_description', 'image_alt_text', 'keywords', 'shipping_notes',
        ];

        $data = array_intersect_key($values, array_flip($allowed));

        $limits = ['title' => 180, 'seo_title' => 70, 'meta_description' => 160, 'image_alt_text' => 180];
        foreach ($limits as $field => $limit) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $data[$field] = mb_substr((string) $data[$field], 0, $limit);
            }
        }

        if (array_key_exists('keywords', $data)) {
            $keywords = $data['keywords'];

            if (is_string($keywords)) {
                $decoded = json_decode($keywords, true);
                $keywords = is_array($decoded)
                    ? $decoded
                    : array_values(array_filter(array_map('trim', explode(',', $keywords))));
            }

            if (! is_array($keywords)) {
                $keywords = [];
            }

            $data['keywords'] = json_encode(array_values(array_map('strval', $keywords)), JSON_UNESCAPED_UNICODE);
        }

        $exists = DB::table('exhibition_artwork_translations')
            ->where('artwork_id', $artworkId)
            ->where('locale', $locale)
            ->exists();

        if ($exists) {
            DB::table('exhibition_artwork_translations')
                ->where('artwork_id', $artworkId)
                ->where('locale', $locale)
                ->update($data + ['updated_by' => $actorId, 'updated_at' => now()]);

            return;
        }

        DB::table('exhibition_artwork_translations')->insert($data + [
            'artwork_id' => $artworkId,
            'locale' => $locale,
            'created_by' => $actorId,
            'updated_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function artworkByPublicId(string $publicId): ?object
    {
        return DB::table('exhibition_artworks')->where('public_id', $publicId)->first();
    }

    private function artworks(): object
    {
        if (! class_exists(\Modules\Exhibition\Application\Artworks\ArtworkService::class)) {
            throw new RuntimeException('The exhibitions artwork service is not available.');
        }

        try {
            return app(\Modules\Exhibition\Application\Artworks\ArtworkService::class);
        } catch (Throwable $exception) {
            throw new RuntimeException('The exhibitions artwork service could not be resolved: '.$exception->getMessage());
        }
    }
}
