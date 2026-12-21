<?php

namespace Modules\PageBuilder\Seo;

use App\Platform\Core\Seo\SitemapContributor;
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

        $pages = DB::table('platform_pages')
            ->where('content_type', 'page')
            ->where('status', 'published')
            ->orderBy('id')
            ->cursor($columns);

        foreach ($pages as $page) {
            $slug = trim((string) ($page->slug ?? ''));

            if ($slug === '') {
                continue;
            }

            $url = route('pages.show', ['slug' => $slug], false);

            yield [
                'loc' => route('pages.show', ['slug' => $slug]),
                'lastmod' => ($page->updated_at ?? $page->published_at ?? null) ? (string) ($page->updated_at ?? $page->published_at) : null,
                'changefreq' => 'weekly',
                'priority' => $slug === 'home' ? '1.0' : '0.7',
            ];
        }
    }
}
