<?php

namespace Modules\PageBuilder\Seo;

use App\Platform\Core\Localization\PageTranslator;
use App\Platform\Core\Localization\PlatformLocale;
use App\Platform\Core\Seo\SeoContributor;
use App\Platform\Core\Seo\SeoData;
use App\Platform\Core\Services\SettingsRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\PageBuilder\ThemeCompositionService;
use Throwable;

final class PageSeoContributor implements SeoContributor
{
    public function module(): string
    {
        return 'page-builder';
    }

    public function supports(Request $request): bool
    {
        return in_array($request->route()?->getName(), ['pages.show', 'front.home'], true);
    }

    public function contribute(SeoData $seo, Request $request): void
    {
        try {
            $page = $this->resolvePage($request);

            if ($page === null) {
                return;
            }

            $localized = app(PageTranslator::class)->localize($page);
            $title = trim((string) ($localized->seo_title ?? '')) ?: trim((string) ($localized->title ?? ''));
            $description = trim((string) ($localized->meta_description ?? '')) ?: trim((string) ($localized->summary ?? ''));
            $canonical = $request->route()?->getName() === 'front.home'
                ? url('/')
                : route('pages.show', ['slug' => (string) $page->slug]);

            try {
                $localeUrls = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
                if (app()->getLocale() !== $localeUrls->defaultLocale()) {
                    $canonical = $localeUrls->withLocale($canonical, app()->getLocale());
                }
            } catch (\Throwable) {
            }

            $seo->title = $title !== '' ? $title : null;
            $seo->description = $description !== '' ? $description : null;
            $seo->canonical = $canonical;
            $seo->ogType = 'website';
            $seo->ogTitle = $title !== '' ? $title : null;
            $seo->ogDescription = $description !== '' ? $description : null;
            $seo->twitterTitle = $seo->ogTitle;
            $seo->twitterDescription = $seo->ogDescription;

            $seo->extra['platform_page_id'] = (int) $page->id;
            $seo->extra['seo_content_type'] = 'page';
            $seo->extra['seo_content_id'] = (int) $page->id;
            $seo->extra['content_title'] = $title;
            $seo->extra['content_description'] = $description;
            $seo->extra['replace_title'] = true;

            if (Route::has('pages.show')) {
                $seo->schema[] = array_filter([
                    '@context' => 'https://schema.org',
                    '@type' => 'WebPage',
                    'name' => $title,
                    'description' => $description,
                    'url' => $canonical,
                    'inLanguage' => str_replace('_', '-', app()->getLocale()),
                ], static fn (mixed $value): bool => $value !== null && $value !== '');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function resolvePage(Request $request): ?object
    {
        $routeName = (string) ($request->route()?->getName() ?? '');
        $slug = null;

        if ($routeName === 'pages.show') {
            $slug = trim((string) ($request->route('slug') ?: $request->segment(2)));
        } elseif ($routeName === 'front.home') {
            $settings = app(SettingsRepository::class)->values();
            $mode = (string) ($settings['front_page.front_page_mode'] ?? 'default');
            $frontPage = (string) ($settings['front_page.front_page'] ?? 'front.home');

            if ($mode === 'static') {
                if (str_starts_with($frontPage, 'platform-page:')) {
                    $slug = substr($frontPage, strlen('platform-page:'));
                } elseif (str_starts_with($frontPage, 'front-builder:')) {
                    $slug = substr($frontPage, strlen('front-builder:'));
                }
            }

            if ($slug === null) {
                $slug = 'home';
            }
        }

        if ($slug === null || trim($slug) === '') {
            return null;
        }

        return DB::table('platform_pages')
            ->where('slug', $slug)
            ->where('content_type', 'page')
            ->where('status', 'published')
            ->first();
    }
}
