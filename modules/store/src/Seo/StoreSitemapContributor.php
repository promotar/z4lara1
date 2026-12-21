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

        $categories = DB::table('store_categories as category')
            ->join('store_category_translations as translation', function ($join) use ($defaultLocale): void {
                $join->on('translation.category_id', '=', 'category.id')
                    ->where('translation.locale', $defaultLocale);
            })
            ->where('category.status', 'active')
            ->orderBy('category.id')
            ->cursor(['category.id', 'category.updated_at', 'translation.slug']);

        foreach ($categories as $category) {
            $slug = trim((string) ($category->slug ?? ''));

            if ($slug === '') {
                continue;
            }

            yield [
                'loc' => route('store.categories.show', ['slug' => $slug]),
                'lastmod' => $category->updated_at ? (string) $category->updated_at : null,
                'changefreq' => 'weekly',
                'priority' => 0.5,
            ];
        }

        foreach (DB::table('store_brands')->where('status', 'active')->orderBy('id')->cursor(['id', 'slug', 'updated_at']) as $brand) {
            $slug = trim((string) ($brand->slug ?? ''));

            if ($slug === '') {
                continue;
            }

            yield [
                'loc' => route('store.brands.show', ['slug' => $slug]),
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

            $alternates = [];
            foreach ($translations as $translation) {
                if (trim((string) $translation->slug) === '') {
                    continue;
                }

                $alternates[(string) $translation->locale] = route(
                    'store.products.show',
                    ['slug' => $translation->slug],
                    false,
                ).'?lang='.urlencode((string) $translation->locale);
            }

            $defaultUrl = route('store.products.show', ['slug' => $default->slug], false);
            $alternates['x-default'] = $defaultUrl;

            yield [
                'loc' => route('store.products.show', ['slug' => $default->slug]),
                'lastmod' => $product->updated_at ? (string) $product->updated_at : null,
                'changefreq' => 'weekly',
                'priority' => 0.7,
                'alternates' => $alternates,
            ];
        }
    }
}
