<?php

namespace Modules\Seo\Services;

use Modules\Seo\Models\SeoSite;
use Throwable;

final class SeoSiteResolver
{
    private ?int $resolvedSiteId = null;

    public function id(): int
    {
        if ($this->resolvedSiteId !== null) {
            return $this->resolvedSiteId;
        }

        $site = SeoSite::query()->where('is_primary', true)->first()
            ?? SeoSite::query()->orderBy('id')->first();

        if ($site !== null) {
            return $this->resolvedSiteId = (int) $site->id;
        }

        $domain = parse_url((string) url('/'), PHP_URL_HOST) ?: (gethostname() ?: 'example.com');

        return $this->resolvedSiteId = (int) SeoSite::query()->create([
            'domain' => $domain,
            'default_locale' => (string) config('app.locale', 'en'),
            'is_primary' => true,
            'settings' => null,
        ])->id;
    }

    public function rememberDomain(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
        $port = parse_url($url, PHP_URL_PORT);

        if (! is_string($host) || trim($host) === '') {
            return;
        }

        $domain = $scheme.'://'.trim($host).($port ? ':'.$port : '');

        try {
            $site = SeoSite::query()->find($this->id());

            if ($site !== null && $site->domain !== $domain) {
                $site->forceFill(['domain' => $domain])->save();
            }
        } catch (Throwable) {
            // Domain persistence is best-effort; canonical URLs still use settings.
        }
    }
}
