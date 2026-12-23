<?php

namespace App\Platform\Client;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Legacy URL registry.
 *
 * Maps public paths (matching the original site structure) to platform
 * content entities. Public links are served directly with HTTP 200; no SEO
 * redirects are generated.
 */
final class UrlRegistry
{
    public function tableExists(): bool
    {
        try {
            return Schema::hasTable('client_urls');
        } catch (Throwable) {
            return false;
        }
    }

    public function normalize(string $path): string
    {
        $path = rawurldecode($path);
        $path = '/'.ltrim($path, '/');
        $path = preg_replace('#/+#', '/', $path) ?: '/';

        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }

    public function publicPath(string $path): string
    {
        $normalized = $this->normalize($path);

        if ($normalized === '/') {
            return '/';
        }

        $segments = array_map('rawurlencode', explode('/', trim($normalized, '/')));

        return '/'.implode('/', $segments).'/';
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function register(
        string $entityType,
        int $entityId,
        string $path,
        string $locale = 'ar',
        ?int $sourceId = null,
        ?string $sourceUrl = null,
        array $meta = [],
    ): bool {
        if (! $this->tableExists()) {
            return false;
        }

        $normalized = $this->normalize($path);
        $existingPath = DB::table('client_urls')->where('path', $normalized)->first();

        if ($existingPath !== null
            && ((string) $existingPath->entity_type !== $entityType
                || (int) $existingPath->entity_id !== $entityId
                || (string) $existingPath->locale !== $locale)) {
            return false;
        }

        $now = now();
        $values = [
            'path' => $normalized,
            'source_id' => $sourceId,
            'source_url' => $sourceUrl,
            'is_active' => true,
            'meta' => $meta !== [] ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'updated_at' => $now,
        ];

        $row = DB::table('client_urls')
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->where('locale', $locale)
            ->first();

        if ($row !== null) {
            DB::table('client_urls')->where('id', $row->id)->update($values);

            return true;
        }

        DB::table('client_urls')->insert($values + [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'locale' => $locale,
            'created_at' => $now,
        ]);

        return true;
    }

    public function lookup(string $path, ?string $locale = null): ?object
    {
        if (! $this->tableExists()) {
            return null;
        }

        $normalized = $this->normalize($path);
        $query = DB::table('client_urls')
            ->where('path', $normalized)
            ->where('is_active', 1);

        if ($locale !== null) {
            $query->where('locale', $locale);
        }

        return $query->first();
    }

    /**
     * @return array<int, object>
     */
    public function activeFor(string $entityType, ?int $entityId = null): array
    {
        if (! $this->tableExists()) {
            return [];
        }

        $query = DB::table('client_urls')
            ->where('entity_type', $entityType)
            ->where('is_active', 1)
            ->orderBy('id');

        if ($entityId !== null) {
            $query->where('entity_id', $entityId);
        }

        return $query->get()->all();
    }

    public function urlFor(string $entityType, int $entityId, string $locale = 'ar', bool $absolute = false): ?string
    {
        if (! $this->tableExists()) {
            return null;
        }

        $path = DB::table('client_urls')
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->where('locale', $locale)
            ->where('is_active', 1)
            ->value('path');

        if (! is_string($path) || $path === '') {
            return null;
        }

        $public = $this->publicPath($path);

        return $absolute ? url($public) : $public;
    }
}
