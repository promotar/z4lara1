<?php

namespace Modules\Seo\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Marks the sitemap as stale whenever dynamic content changes.
 *
 * The next sitemap request regenerates chunks lazily with a lock, so content
 * additions/deletions are reflected immediately without editing core or
 * relying on an external cron process.
 */
final class SitemapInvalidator
{
    public static function cacheKey(?int $siteId = null): string
    {
        return 'seo:sitemap:dirty:'.($siteId ?? 'default');
    }

    public function markDirty(?int $siteId = null): void
    {
        try {
            $siteId ??= app(SeoSiteResolver::class)->id();
        } catch (\Throwable) {
            $siteId = null;
        }

        Cache::forever(self::cacheKey($siteId), time());
        Cache::forget('seo:sitemap:lock:'.($siteId ?? 'default'));
    }

    public function isDirty(?int $siteId = null): bool
    {
        try {
            $siteId ??= app(SeoSiteResolver::class)->id();
        } catch (\Throwable) {
            $siteId = null;
        }

        return Cache::has(self::cacheKey($siteId));
    }

    public function clear(?int $siteId = null): void
    {
        try {
            $siteId ??= app(SeoSiteResolver::class)->id();
        } catch (\Throwable) {
            $siteId = null;
        }

        Cache::forget(self::cacheKey($siteId));
    }
}
