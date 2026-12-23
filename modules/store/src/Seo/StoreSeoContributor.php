<?php

namespace Modules\Store\Seo;

use App\Platform\Core\Seo\Robots;
use App\Platform\Core\Seo\SeoContributor;
use App\Platform\Core\Seo\SeoData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Store\Application\Reviews\ProductReviewService;
use Modules\Store\Application\Storefront\StorefrontCatalogService;
use Throwable;

/**
 * SEO adapter for Store product and catalog pages.
 */
final class StoreSeoContributor implements SeoContributor
{
    public function __construct(
        private readonly StorefrontCatalogService $catalog,
        private readonly ProductReviewService $reviews,
    ) {
    }

    public function module(): string
    {
        return 'store';
    }

    public function supports(Request $request): bool
    {
        return in_array($request->route()?->getName(), [
            'store.index',
            'client.shop',
            'store.products.show',
            'client.product',
            'client.product-short',
            'store.artworks.index',
            'store.categories.show',
            'client.product-category',
            'store.brands.index',
            'store.brands.show',
            'client.brands',
            'client.brand',
            'store.search',
        ], true);
    }

    public function contribute(SeoData $seo, Request $request): void
    {
        try {
            match ($request->route()?->getName()) {
                'store.products.show', 'client.product', 'client.product-short' => $this->product($seo, $request),
                'store.index' => $this->catalogPage($seo, ...$this->storeCatalogCopy('store')),
                'client.shop' => $this->catalogPage($seo, ...$this->storeCatalogCopy('shop')),
                'store.artworks.index' => $this->catalogPage($seo, 'Artworks', 'Browse original artworks available through the store.'),
                'store.categories.show', 'client.product-category' => $this->category($seo, $request),
                'store.brands.index', 'client.brands' => $this->brandsIndex($seo, $request),
                'store.brands.show', 'client.brand' => $this->brand($seo, $request),
                'store.search' => $this->search($seo, $request),
                default => null,
            };
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function product(SeoData $seo, Request $request): void
    {
        $slug = (string) ($request->route('slug') ?: $request->segment(2));
        $this->applyProductSeo($seo, $slug);
    }

    /**
     * Applies the full product SEO block for Store routes and legacy-resolved
     * original /shop/.../ URLs. The canonical is always the original URL.
     */
    public function applyProductSeo(SeoData $seo, string $slug, ?string $canonicalOverride = null): void
    {
        $product = $this->catalog->product($slug);

        if ($product === null || ($product['source_owner'] ?? null) === 'exhibitions') {
            return;
        }

        $rawMetaDescription = trim(strip_tags((string) ($product['meta_description'] ?? '')));
        $description = $rawMetaDescription !== ''
            ? $rawMetaDescription
            : $this->text($product['short_description'] ?? $product['description'] ?? null, 160);
        $baseCanonical = $this->catalog->productUrl((int) $product['id'], (string) $product['slug'], $this->defaultLocale());
        $canonical = $canonicalOverride ?: $this->catalog->productUrl((int) $product['id'], (string) $product['slug']);

        $seo->title = trim((string) ($product['meta_title'] ?: $product['name'])) ?: null;
        $seo->description = $description;
        $seo->canonical = $canonical;
        $seo->alternates = $this->localeAlternates($baseCanonical);
        $seo->ogType = 'product';
        $seo->ogTitle = $seo->title;
        $seo->ogDescription = $description;
        $seo->twitterTitle = $seo->title;
        $seo->twitterDescription = $description;

        $image = $this->image($product);
        if ($image !== null) {
            $seo->image = $image;
            $seo->imageAlt = $product['name'];
            $seo->twitterImage = $image;
            $seo->twitterCard = 'summary_large_image';
        }

        $seo->extra['store_product_id'] = (int) $product['id'];
        $seo->extra['store_product_slug'] = (string) $product['slug'];
        $seo->extra['content_title'] = strip_tags((string) ($product['name'] ?? ''));
        $seo->extra['content_description'] = strip_tags((string) ($product['short_description'] ?? $product['description'] ?? ''));
        $seo->extra['content_text'] = implode(' ', array_filter([
            strip_tags((string) ($product['name'] ?? '')),
            strip_tags((string) ($product['short_description'] ?? '')),
            strip_tags((string) ($product['description'] ?? '')),
        ]));
        $seo->extra['replace_title'] = true;
        $seo->extra['skip_site_title_suffix'] = true;

        $seo->schema[] = $this->productSchema($product, $seo, $canonical, $description, $image);
        $seo->schema[] = $this->breadcrumbs([
            ['name' => 'Home', 'item' => url('/')],
            ['name' => 'Store', 'item' => route('store.index')],
            ['name' => $product['name'], 'item' => $canonical],
        ]);
    }

    private function defaultLocale(): string
    {
        try {
            return (string) app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
        } catch (\Throwable) {
            return 'ar';
        }
    }

    private function siteName(): string
    {
        try {
            $value = trim((string) (app(\App\Platform\Core\Services\SettingsRepository::class)->values()['general.site_title'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        } catch (\Throwable) {
        }

        $fallback = trim((string) config('app.name', 'Store'));

        return $fallback !== '' ? $fallback : 'Store';
    }

    /**
     * @return array{0:string,1:string,2:?string}
     */
    private function storeCatalogCopy(string $key): array
    {
        $locale = app()->getLocale();
        $isEnglish = str_starts_with(strtolower($locale), 'en');
        $siteName = $this->siteName();
        $descriptionAr = 'تسوّق المنتجات المتوفرة في متجرنا الإلكتروني وتصفّح الأقسام والبراندات.';
        $descriptionEn = 'Browse the products available in our online store and explore categories and brands.';

        if ($key === 'shop') {
            $title = $isEnglish ? 'Shop | '.$siteName : 'التسوق | '.$siteName;
            $path = '/shop/';
        } else {
            $title = $isEnglish ? 'Store | '.$siteName : 'المتجر | '.$siteName;
            $path = '/store';
        }

        $canonical = url($path);
        if ($key === 'shop') {
            $canonical = rtrim($canonical, '/').'/';
        }
        try {
            $localeUrls = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
            if ($locale !== $localeUrls->defaultLocale()) {
                $canonical = $localeUrls->withLocale($canonical, $locale);
            }
        } catch (\Throwable) {
        }

        return [$title, $isEnglish ? $descriptionEn : $descriptionAr, $canonical];
    }

    private function catalogPage(SeoData $seo, string $title, string $description, ?string $canonical = null): void
    {
        $seo->title = $title;
        $seo->description = $description;
        if (is_string($canonical) && $canonical !== '') {
            $seo->canonical = $canonical;
        }
        $seo->ogTitle = $title;
        $seo->ogDescription = $description;
        $seo->twitterTitle = $title;
        $seo->twitterDescription = $description;
        $seo->ogType = 'website';
        $seo->extra['replace_title'] = true;
        $seo->schema[] = $this->collectionSchema($seo, $title);
        $seo->schema[] = $this->breadcrumbs([
            ['name' => 'Home', 'item' => url('/')],
            ['name' => $title, 'item' => $seo->canonical],
        ]);
    }


    private function category(SeoData $seo, Request $request): void
    {
        $slug = trim((string) ($request->route('slug') ?: ''));
        if ($slug === '' && is_string($request->route('path'))) {
            $slug = rawurldecode(basename(rtrim((string) $request->route('path'), '/')));
        }
        if ($slug === '') {
            $slug = trim((string) $request->segment(3));
        }

        if ($slug === '') {
            return;
        }

        $locale = (string) app()->getLocale();
        $baseQuery = fn () => \Illuminate\Support\Facades\DB::table('store_category_translations as translation')
            ->join('store_categories as category', 'category.id', '=', 'translation.category_id')
            ->where('translation.slug', $slug)
            ->where('category.status', 'active');

        $row = (clone $baseQuery())->where('translation.locale', $locale)
            ->first(['category.id', 'translation.name', 'translation.meta_title', 'translation.meta_description', 'translation.description']);
        if ($row === null) {
            $row = $baseQuery()->first(['category.id', 'translation.name', 'translation.meta_title', 'translation.meta_description', 'translation.description']);
        }

        if ($row === null) {
            return;
        }

        $path = app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class)->categoryPath((int) $row->id, $locale);
        $encodedPath = implode('/', array_map(
            static fn (string $segment): string => preg_replace_callback('/%[0-9A-F]{2}/', static fn (array $m): string => strtolower($m[0]), rawurlencode($segment)) ?? rawurlencode($segment),
            explode('/', $path)
        ));
        $baseCanonical = rtrim(url('/product-category/'.$encodedPath), '/').'/';
        $canonical = $baseCanonical;
        try {
            $localeUrls = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
            if ($locale !== $localeUrls->defaultLocale()) {
                $canonical = $localeUrls->withLocale($baseCanonical, $locale);
            }
        } catch (\Throwable) {
        }

        $title = trim((string) ($row->meta_title ?: $row->name)) ?: null;
        $description = $this->text($row->meta_description ?: $row->description, 160);
        if ($description === '') {
            $isEnglish = str_starts_with(strtolower($locale), 'en');
            $description = $isEnglish
                ? 'Browse '.$row->name.' products from our store.'
                : 'استعرض منتجات '.$row->name.' من متجرنا.';
        }

        $seo->title = $title;
        $seo->description = $description;
        $seo->canonical = $canonical;
        $seo->ogType = 'website';
        $seo->ogTitle = $title;
        $seo->ogDescription = $description;
        $seo->twitterTitle = $title;
        $seo->twitterDescription = $description;
        $seo->extra['store_category_id'] = (int) $row->id;
        $seo->extra['seo_content_type'] = 'store_category';
        $seo->extra['seo_content_id'] = (int) $row->id;
        $seo->extra['replace_title'] = true;
        $seo->alternates = $this->localeAlternates($baseCanonical);
        $seo->schema[] = $this->collectionSchema($seo, (string) $row->name);
        $seo->schema[] = $this->breadcrumbs([
            ['name' => 'Home', 'item' => url('/')],
            ['name' => 'Store', 'item' => route('store.index')],
            ['name' => (string) $row->name, 'item' => $canonical],
        ]);
    }

    private function brandsIndex(SeoData $seo, Request $request): void
    {
        $isEnglish = str_starts_with(strtolower((string) app()->getLocale()), 'en');
        $siteName = $this->siteName();
        $title = $isEnglish ? 'Brands | '.$siteName : 'البراندات | '.$siteName;
        $description = $isEnglish
            ? 'Browse the brands available in our store and explore products by brand.'
            : 'تعرّف على البراندات المتوفرة في متجرنا وتصفّح المنتجات حسب البراند.';
        $canonical = rtrim(url('/brands'), '/').'/';
        try {
            $localeUrls = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
            if (app()->getLocale() !== $localeUrls->defaultLocale()) {
                $canonical = $localeUrls->withLocale($canonical, app()->getLocale());
            }
        } catch (\Throwable) {
        }

        $seo->title = $title;
        $seo->description = $description;
        $seo->canonical = $canonical;
        $seo->ogType = 'website';
        $seo->ogTitle = $title;
        $seo->ogDescription = $description;
        $seo->twitterTitle = $title;
        $seo->twitterDescription = $description;
        $seo->extra['replace_title'] = true;
        $seo->alternates = $this->localeAlternates(rtrim(url('/brands'), '/').'/');
        $seo->schema[] = $this->collectionSchema($seo, $title);
        $seo->schema[] = $this->breadcrumbs([
            ['name' => 'Home', 'item' => url('/')],
            ['name' => 'Store', 'item' => route('store.index')],
            ['name' => $isEnglish ? 'Brands' : 'البراندات', 'item' => $canonical],
        ]);
    }

    private function brand(SeoData $seo, Request $request): void
    {
        $slug = trim((string) ($request->route('slug') ?: $request->segment(3)));
        $slug = app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class)->resolveBrandSlug($slug);

        if ($slug === '') {
            return;
        }

        $row = \Illuminate\Support\Facades\DB::table('store_brands')
            ->where('slug', $slug)
            ->where('status', 'active')
            ->first(['id', 'name', 'description', 'logo_path']);

        if ($row === null) {
            return;
        }

        $isEnglish = str_starts_with(strtolower((string) app()->getLocale()), 'en');
        $title = trim((string) $row->name) ?: null;
        $description = $this->text($row->description, 160);
        if ($description === '') {
            $description = $isEnglish
                ? 'Browse '.$row->name.' products available in our store.'
                : 'استعرض منتجات '.$row->name.' المتوفرة في متجرنا.';
        }
        $canonical = rtrim(url('/brand/'.rawurlencode($slug)), '/').'/';
        try {
            $localeUrls = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
            if (app()->getLocale() !== $localeUrls->defaultLocale()) {
                $canonical = $localeUrls->withLocale($canonical, app()->getLocale());
            }
        } catch (\Throwable) {
        }

        $seo->title = $title;
        $seo->description = $description;
        $seo->canonical = $canonical;
        $seo->ogTitle = $title;
        $seo->ogDescription = $description;
        $seo->twitterTitle = $title;
        $seo->twitterDescription = $description;
        $seo->ogType = 'website';
        if (filled($row->logo_path)) {
            $image = url('/storage/'.ltrim((string) $row->logo_path, '/'));
            $seo->image = $image;
            $seo->imageAlt = (string) $row->name;
            $seo->twitterImage = $image;
            $seo->twitterCard = 'summary_large_image';
        }
        $seo->extra['store_brand_id'] = (int) $row->id;
        $seo->extra['seo_content_type'] = 'store_brand';
        $seo->extra['seo_content_id'] = (int) $row->id;
        $seo->extra['replace_title'] = true;
        $seo->alternates = $this->localeAlternates(rtrim(url('/brand/'.rawurlencode($slug)), '/').'/');
        $seo->schema[] = $this->collectionSchema($seo, (string) $row->name);
        $seo->schema[] = $this->breadcrumbs([
            ['name' => 'Home', 'item' => url('/')],
            ['name' => 'Store', 'item' => route('store.index')],
            ['name' => (string) $row->name, 'item' => $canonical],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function localeAlternates(string $baseUrl): array
    {
        $localeUrls = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
        $defaultLocale = app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
        $alternates = [];
        foreach (array_keys(app(\App\Platform\Core\Localization\PlatformLocale::class)->languages()) as $code) {
            $code = (string) $code;
            $alternates[$code] = $code === $defaultLocale
                ? $baseUrl
                : $localeUrls->withLocale($baseUrl, $code);
        }
        $alternates['x-default'] = $baseUrl;

        return $alternates;
    }

    private function search(SeoData $seo, Request $request): void
    {
        $term = trim((string) $request->query('q', ''));

        $seo->title = $term !== '' ? 'Store search: '.$term : 'Store search';
        $seo->description = 'Search the store.';
        $seo->ogTitle = $seo->title;
        $seo->ogDescription = $seo->description;
        $seo->extra['replace_title'] = true;
        $seo->robots = $seo->robots->merge(Robots::noindex());
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function productSchema(array $product, SeoData $seo, string $canonical, ?string $description, ?string $image): array
    {
        $price = $product['price']['minor'] ?? null;
        $currency = (string) ($product['price']['currency'] ?? 'JOD');
        $available = (bool) ($product['available'] ?? false);

        $digits = strtoupper($currency) === 'JOD' ? 3 : 2;
        $offers = $price === null ? null : [
            '@type' => 'Offer',
            'url' => $canonical,
            'price' => number_format(((int) $price) / (10 ** $digits), 2, '.', ''),
            'priceCurrency' => $currency,
            'availability' => $available ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        ];

        $schema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product['name'],
            'description' => $description,
            'sku' => $product['sku'] ?? null,
            'image' => $image,
            'url' => $canonical,
            'brand' => filled($product['brand_name'] ?? null)
                ? ['@type' => 'Brand', 'name' => $product['brand_name']]
                : null,
            'category' => $product['categories']->first()['name'] ?? null,
            'offers' => $offers,
        ], static fn (mixed $value): bool => $value !== null && $value !== [] && $value !== '');

        $rating = $this->reviews->forProduct((int) $product['id']);
        if ((int) ($rating['count'] ?? 0) > 0 && (float) ($rating['average'] ?? 0) > 0) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => number_format((float) $rating['average'], 1, '.', ''),
                'reviewCount' => (int) $rating['count'],
                'bestRating' => '5',
                'worstRating' => '1',
            ];
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function image(array $product): ?string
    {
        $media = $product['media'] ?? null;

        if ($media instanceof \Illuminate\Support\Collection) {
            $first = $media->first();
        } elseif (is_array($media)) {
            $first = reset($media);
        } else {
            $first = null;
        }

        $url = is_array($first)
            ? ($first['url'] ?? $first['src'] ?? null)
            : (is_string($first) ? $first : null);

        if (! filled($url)) {
            return null;
        }

        $url = (string) $url;

        return str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
            ? $url
            : url($url);
    }

    /**
     * @return array<string, mixed>
     */
    private function collectionSchema(SeoData $seo, string $name): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $name,
            'description' => $seo->description,
            'url' => $seo->canonical,
            'inLanguage' => str_replace('_', '-', app()->getLocale()),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * @param  array<int, array{name: string, item: ?string}>  $items
     * @return array<string, mixed>
     */
    private function breadcrumbs(array $items): array
    {
        $elements = [];

        foreach (array_values($items) as $index => $item) {
            $entry = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
            ];

            if (filled($item['item'])) {
                $entry['item'] = $item['item'];
            }

            $elements[] = $entry;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    private function text(?string $value, int $limit): ?string
    {
        $value = trim(strip_tags((string) $value));

        if ($value === '') {
            return null;
        }

        return Str::limit($value, $limit);
    }
}
