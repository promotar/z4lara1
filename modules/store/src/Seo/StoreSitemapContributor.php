<?php

namespace Modules\Store\Seo;

use App\Platform\Core\Seo\SitemapContributor;
use Illuminate\Support\Facades\DB;

/**
 * Adds public Store product URLs to the sitemap while Store is active.
 */
final class StoreSitemapContributor implements SitemapContributor
{
    public function module(): string
    {
        return 'store';
    }

    public function sitemapEntries(): iterable
    {
        $products = DB::table('store_products as product')
            ->where('product.status', 'published')
            ->where('product.visibility', 'public')
            ->where('product.type_code', '!=', 'artwork')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('store_external_sellables as external')
                    ->whereColumn('external.product_id', 'product.id');
            })
            ->orderBy('product.id')
            ->cursor();

        $defaultLocale = (string) app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();

        $catalog = app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class);
        $productPaths = DB::table('client_urls')
            ->where('entity_type', 'product')
            ->where('is_active', 1)
            ->orderBy('id')
            ->get(['entity_id', 'path'])
            ->groupBy('entity_id')
            ->map(static fn ($rows): string => (string) $rows->first()->path);

        $categoryRows = DB::table('store_categories as category')
            ->join('store_category_translations as translation', function ($join) use ($defaultLocale): void {
                $join->on('translation.category_id', '=', 'category.id')
                    ->where('translation.locale', $defaultLocale);
            })
            ->where('category.status', 'active')
            ->orderBy('category.id')
            ->get(['category.id', 'category.parent_id', 'category.updated_at', 'translation.slug']);
        $categoryMap = [];
        foreach ($categoryRows as $row) {
            $categoryMap[(int) $row->id] = $row;
        }
        foreach ($categoryRows as $category) {
            $segments = [];
            $current = $category;
            $seen = [];
            while ($current !== null && ! in_array((int) $current->id, $seen, true)) {
                $seen[] = (int) $current->id;
                $slug = trim((string) ($current->slug ?? ''));
                if ($slug !== '') {
                    array_unshift($segments, $slug);
                }
                $parentId = $current->parent_id ? (int) $current->parent_id : 0;
                $current = $parentId > 0 ? ($categoryMap[$parentId] ?? null) : null;
            }
            if ($segments === []) {
                continue;
            }
            $encoded = implode('/', array_map(
                static fn (string $segment): string => preg_replace_callback('/%[0-9A-F]{2}/', static fn (array $m): string => strtolower($m[0]), rawurlencode($segment)) ?? rawurlencode($segment),
                $segments
            ));

            yield [
                'loc' => rtrim(url('/product-category/'.$encoded), '/').'/',
                'lastmod' => $category->updated_at ? (string) $category->updated_at : null,
                'changefreq' => 'weekly',
                'priority' => 0.5,
            ];
        }

        yield [
            'loc' => rtrim(url('/brands'), '/').'/',
            'changefreq' => 'weekly',
            'priority' => 0.5,
        ];

        foreach (DB::table('store_brands')->where('status', 'active')->orderBy('id')->cursor(['id', 'slug', 'updated_at']) as $brand) {
            $slug = trim((string) ($brand->slug ?? ''));

            if ($slug === '') {
                continue;
            }

            yield [
                'loc' => rtrim(url('/brand/'.rawurlencode($slug)), '/').'/',
                'lastmod' => $brand->updated_at ? (string) $brand->updated_at : null,
                'changefreq' => 'weekly',
                'priority' => 0.4,
            ];
        }

        foreach ($products as $product) {
            $translations = DB::table('store_product_translations')
                ->where('product_id', $product->id)
                ->get(['locale', 'slug']);

            $default = $translations->firstWhere('locale', (string) $product->default_locale)
                ?? $translations->first();

            if ($default === null || trim((string) $default->slug) === '') {
                continue;
            }

            $registeredPath = $productPaths->get((int) $product->id);
            $defaultUrl = is_string($registeredPath) && trim($registeredPath) !== ''
                ? $catalog->absolutePublicPath($registeredPath)
                : $catalog->productUrlBySlug((string) $default->slug, $defaultLocale);

            $alternates = [];
            $availableLocales = [];
            try {
                $availableLocales = array_keys(app(\App\Platform\Core\Localization\PlatformLocale::class)->languages());
            } catch (\Throwable) {
                $availableLocales = ['ar', 'en'];
            }
            try {
                $strategy = app(\App\Platform\Core\Seo\LocaleUrlStrategy::class);
                foreach ($availableLocales as $code) {
                    $code = (string) $code;
                    $alternates[$code] = $code === $defaultLocale
                        ? $defaultUrl
                        : $strategy->withLocale($defaultUrl, $code);
                }
            } catch (\Throwable) {
                foreach ($availableLocales as $code) {
                    $code = (string) $code;
                    $alternates[$code] = $code === $defaultLocale ? $defaultUrl : $defaultUrl.'?lang='.urlencode($code);
                }
            }
            $alternates['x-default'] = $defaultUrl;

            yield [
                'loc' => $defaultUrl,
                'lastmod' => $product->updated_at ? (string) $product->updated_at : null,
                'changefreq' => 'weekly',
                'priority' => 0.7,
                'alternates' => $alternates,
            ];
        }
    }
}
