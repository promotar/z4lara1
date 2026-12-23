<?php

namespace Modules\PageBuilder\Seo;

use App\Platform\Core\Seo\SitemapContributor;
use App\Platform\Core\Services\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PageSitemapContributor implements SitemapContributor
{
    public function module(): string
    {
        return 'page-builder';
    }

    public function sitemapEntries(): iterable
    {
        $columns = ['id', 'title', 'slug', 'updated_at'];

        if (Schema::hasColumn('platform_pages', 'published_at')) {
            $columns[] = 'published_at';
        }

        $frontSetting = '';
        try {
            $frontSetting = (string) (app(SettingsRepository::class)->values()['front_page.front_page'] ?? '');
        } catch (\Throwable) {
        }
        $frontSlug = str_starts_with($frontSetting, 'platform-page:') ? substr($frontSetting, strlen('platform-page:')) : '';

        $pages = DB::table('platform_pages')
            ->where('content_type', 'page')
            ->where('status', 'published')
            ->orderBy('id')
            ->cursor($columns);

        foreach ($pages as $page) {
            $slug = trim((string) ($page->slug ?? ''));

            if ($slug === '' || $slug === $frontSlug || $slug === 'store' || $slug === 'home') {
                continue;
            }

            $loc = rtrim(route('pages.show', ['slug' => $slug]), '/').'/';
            try {
                $registryRows = app(\App\Platform\Client\UrlRegistry::class)->activeFor('page', (int) $page->id);
                if ($registryRows !== []) {
                    $registered = app(\App\Platform\Client\UrlRegistry::class)->normalize((string) $registryRows[0]->path);
                    if ($registered !== '/'.$slug) {
                        $public = app(\App\Platform\Client\UrlRegistry::class)->publicPath($registered);
                        $loc = rtrim(url($public), '/').'/';
                    }
                }
            } catch (\Throwable) {
            }

            yield [
                'loc' => $loc,
                'lastmod' => ($page->updated_at ?? $page->published_at ?? null) ? (string) ($page->updated_at ?? $page->published_at) : null,
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ];
        }
    }
}
