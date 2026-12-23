<?php

namespace App\Platform\Client;

use App\Platform\Core\Seo\Robots;
use App\Platform\Core\Seo\SeoContributor;
use App\Platform\Core\Seo\SeoData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Applies SEO metadata to legacy client URLs resolved directly (HTTP 200).
 */
final class ClientSeoContributor implements SeoContributor
{
    public function __construct(private readonly UrlRegistry $urls) {}

    public function module(): string
    {
        return 'client-urls';
    }

    public function supports(Request $request): bool
    {
        return $request->route()?->getName() === 'client.resolve';
    }

    public function contribute(SeoData $seo, Request $request): void
    {
        $path = (string) ($request->route('path') ?? '');
        $row = $this->urls->lookup($path, app()->getLocale());
        if ($row === null) {
            try {
                $defaultLocale = app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
                $row = $this->urls->lookup($path, $defaultLocale);
            } catch (\Throwable) {
                $row = null;
            }
        }
        if ($row === null) {
            return;
        }

        if ((string) $row->entity_type === 'post') {
            $this->post($seo, $row);
        } elseif ((string) $row->entity_type === 'page') {
            $this->page($seo, $row);
        } elseif (in_array((string) $row->entity_type, ['product'], true)) {
            $this->product($seo, $row);
        }
    }

    private function product(SeoData $seo, object $row): void
    {
        $meta = json_decode((string) ($row->meta ?? '{}'), true) ?: [];
        $slug = trim((string) ($meta['slug'] ?? ''));
        if ($slug === '') {
            $slug = basename((string) $row->path);
        }
        if ($slug === '') {
            return;
        }

        try {
            $catalog = app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class);
            $canonical = $catalog->absolutePublicPath((string) $row->path);
            $locale = (string) app()->getLocale();
            try {
                $strategy = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
                $canonical = $strategy->withLocale($canonical, $locale);
            } catch (\Throwable) {
            }
            app(\Modules\Store\Seo\StoreSeoContributor::class)->applyProductSeo($seo, $slug, $canonical);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function page(SeoData $seo, object $row): void
    {
        $page = DB::table('platform_pages')->where('id', (int) $row->entity_id)->first();
        if ($page === null) {
            return;
        }
        $meta = DB::table('seo_meta')
            ->where('seoable_type', 'page')
            ->where('seoable_id', (int) $page->id)
            ->whereIn('locale', [app()->getLocale(), 'ar', ''])
            ->orderByRaw("CASE WHEN locale = ? THEN 0 WHEN locale = 'ar' THEN 1 ELSE 2 END", [app()->getLocale()])
            ->first();
        $title = trim((string) ($meta->title ?? $page->seo_title ?? $page->title));
        $description = trim((string) ($meta->description ?? $page->meta_description ?? ''));
        $canonical = trim((string) ($meta->canonical ?? '')) ?: url($this->urls->publicPath((string) $row->path));
        if ($title !== '') {
            $seo->title = $title;
            $seo->ogTitle = trim((string) ($meta->og_title ?? $title));
            $seo->twitterTitle = $seo->ogTitle;
        }
        if ($description !== '') {
            $seo->description = $description;
            $seo->ogDescription = trim((string) ($meta->og_description ?? $description));
            $seo->twitterDescription = $seo->ogDescription;
        }
        $seo->canonical = $canonical;
        if ($meta && filled($meta->robots)) {
            $robots = strtolower((string) $meta->robots);
            $seo->robots = $seo->robots->merge(new Robots(
                index: ! str_contains($robots, 'noindex'),
                follow: ! str_contains($robots, 'nofollow'),
            ));
        }
        $seo->extra['replace_title'] = true;
        $seo->extra['seo_content_type'] = 'page';
        $seo->extra['seo_content_id'] = (int) $page->id;
        $seo->schema[] = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => $title,
            'description' => $description,
            'url' => $canonical,
            'inLanguage' => $this->defaultLanguage(),
        ], static fn (mixed $v): bool => $v !== null && $v !== '');
    }

    private function post(SeoData $seo, object $row): void
    {
        $post = DB::table('blog_posts')
            ->where('id', (int) $row->entity_id)
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->first();
        if ($post === null) {
            return;
        }

        $title = trim((string) ($post->seo_title ?: $post->meta_title ?: $post->title));
        $description = trim((string) ($post->seo_description ?: $post->meta_description ?: $post->excerpt));
        if (mb_strlen($description) > 320) {
            $description = mb_substr($description, 0, 317).'...';
        }
        $canonical = trim((string) $post->canonical_url) ?: url($this->urls->publicPath((string) $row->path));

        if ($title !== '') {
            $seo->title = $title;
            $seo->ogTitle = trim((string) ($post->seo_social_title ?: $title));
            $seo->twitterTitle = $seo->ogTitle;
        }
        if ($description !== '') {
            $seo->description = $description;
            $seo->ogDescription = trim((string) ($post->seo_social_description ?: $description));
            $seo->twitterDescription = $seo->ogDescription;
        }
        $seo->canonical = $canonical;
        $seo->robots = $seo->robots->merge(new Robots(
            index: (bool) ($post->robots_index ?? true),
            follow: (bool) ($post->robots_follow ?? true),
        ));
        $seo->ogType = 'article';
        $seo->extra['replace_title'] = true;
        $seo->extra['seo_content_type'] = 'blog_post';
        $seo->extra['seo_content_id'] = (int) $post->id;
        $seo->extra['blog_post_id'] = (int) $post->id;

        $image = trim((string) $post->featured_image);
        if ($image !== '') {
            $absolute = str_starts_with($image, 'http://') || str_starts_with($image, 'https://') ? $image : url($image);
            $seo->image = $absolute;
            $seo->imageAlt = trim((string) ($post->featured_image_alt ?: $title));
            $seo->twitterImage = $absolute;
            $seo->twitterCard = 'summary_large_image';
        }

        $siteName = '';
        $siteLogo = '';
        try {
            $settings = app(\App\Platform\Core\Services\SettingsRepository::class)->values();
            $siteName = trim((string) ($settings['general.site_title'] ?? ''));
            $siteLogo = trim((string) ($settings['general.site_logo'] ?? ''));
        } catch (\Throwable) {
        }
        if ($siteName === '') {
            $siteName = trim((string) config('app.name', ''));
        }
        if ($siteName === '') {
            $siteName = 'Store';
        }

        $organization = array_filter([
            '@type' => 'Organization',
            'name' => $siteName,
            'logo' => $siteLogo !== ''
                ? [
                    '@type' => 'ImageObject',
                    'url' => str_starts_with($siteLogo, 'http://') || str_starts_with($siteLogo, 'https://')
                        ? $siteLogo
                        : url($siteLogo),
                ]
                : null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        $seo->schema[] = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $title,
            'description' => $description,
            'datePublished' => $post->published_at ? (string) $post->published_at : null,
            'dateModified' => $post->updated_at ? (string) $post->updated_at : null,
            'mainEntityOfPage' => $canonical,
            'image' => $seo->image,
            'author' => $organization,
            'publisher' => $organization,
            'inLanguage' => $this->defaultLanguage(),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private function defaultLanguage(): string
    {
        try {
            return (string) app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
        } catch (\Throwable) {
            return 'ar';
        }
    }
}
