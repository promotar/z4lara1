<?php

namespace Modules\Store\Seo;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StoreSeoContentProvider
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'store_product' => [
                'type' => 'store_product',
                'sitemap_file' => 'product',
                'module' => 'store',
                'label_key' => 'seo::ui.content_type_store_product',
                'table' => 'store_products',
                'extra_key' => 'store_product_id',
                'custom_title' => ['meta_title'],
                'custom_description' => ['meta_description'],
                'public_url' => static function (object $record): ?string {
                    try {
                        return app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class)->productUrlById((int) $record->id);
                    } catch (\Throwable) {
                        return null;
                    }
                },
                'public_route' => 'store.products.show',
                'public_parameter' => 'slug',
                'public_prefix' => 'store/products',
                'admin_route' => 'admin.plugins.store.products.index',
                'url_pattern' => '#^/store/products/[^/]+$#',
                'records' => fn (): Builder => DB::table('store_products as product')
                    ->join('store_product_translations as translation', function ($join): void {
                        $join->on('translation.product_id', '=', 'product.id')
                            ->on('translation.locale', '=', 'product.default_locale');
                    })
                    ->select([
                        'product.id',
                        'translation.name as title',
                        'translation.slug',
                        'translation.meta_title',
                        'translation.meta_description',
                        'translation.short_description',
                        'translation.description',
                        'product.updated_at',
                    ])
                    ->where('product.status', 'published')
                    ->where('product.visibility', 'public')
                    ->where('product.type_code', '!=', 'artwork')
                    ->whereNotExists(function (Builder $query): void {
                        $query->selectRaw('1')
                            ->from('store_external_sellables as external')
                            ->whereColumn('external.product_id', 'product.id');
                    }),
                'record_for_url' => static function (string $url, array $segments): ?int {
                    $id = DB::table('store_product_translations')->where('slug', $segments[2] ?? '')->value('product_id');

                    return $id ? (int) $id : null;
                },
                'images' => function (string $path, array $segments, bool $includeFeatured): array {
                    if (preg_match('#^/store/products/[^/]+$#', $path) !== 1 || count($segments) !== 3) {
                        return [];
                    }

                    $media = DB::table('store_products as product')
                        ->join('store_product_translations as translation', function ($join): void {
                            $join->on('translation.product_id', '=', 'product.id')
                                ->on('translation.locale', '=', 'product.default_locale');
                        })
                        ->join('store_product_media as product_media', 'product_media.product_id', '=', 'product.id')
                        ->join('store_media_assets as asset', 'asset.id', '=', 'product_media.media_asset_id')
                        ->where('translation.slug', $segments[2])
                        ->where('product_media.visibility', 'public')
                        ->where('asset.status', 'ready')
                        ->when(! $includeFeatured, fn (Builder $query) => $query->where('product_media.role', '!=', 'cover'))
                        ->orderByDesc('product_media.is_primary')
                        ->orderBy('product_media.position')
                        ->limit(10)
                        ->pluck('asset.path')
                        ->all();

                    return array_map(static function (mixed $assetPath): string {
                        $path = trim((string) $assetPath);

                        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://') ? $path : url('/storage/'.ltrim($path, '/'));
                    }, $media);
                },
            ],
            'store_category' => [
                'type' => 'store_category',
                'extra_key' => 'store_category_id',
                'sitemap_file' => 'product_category',
                'module' => 'store',
                'label_key' => 'seo::ui.content_type_store_category',
                'table' => 'store_categories',
                'public_route' => 'store.categories.show',
                'public_prefix' => 'product-category',
                'admin_route' => 'admin.plugins.store.categories.index',
                'url_pattern' => '#^(?:/product-category/.+|/store/categories/[^/]+)$#',
            ],
            'store_brand' => [
                'type' => 'store_brand',
                'extra_key' => 'store_brand_id',
                'sitemap_file' => 'product_brand',
                'module' => 'store',
                'label_key' => 'seo::ui.content_type_store_brand',
                'table' => 'store_brands',
                'public_route' => 'store.brands.show',
                'public_prefix' => 'brand',
                'admin_route' => 'admin.plugins.store.brands.index',
                'url_pattern' => '#^(?:/store)?/brand/[^/]+/?$#',
            ],
        ];
    }

    /**
     * @return array{type:string,id:int}|null
     */
    public function resolveContent(Request $request): ?array
    {
        $routeName = (string) ($request->route()?->getName() ?? '');
        $slug = trim((string) ($request->route('slug') ?: $request->segment(3)));

        if ($slug === '') {
            return null;
        }

        if ($routeName === 'store.products.show') {
            $id = DB::table('store_product_translations')->where('slug', $slug)->value('product_id');

            return $id ? ['type' => 'store_product', 'id' => (int) $id] : null;
        }

        if (in_array($routeName, ['store.categories.show', 'client.product-category'], true)) {
            if ($routeName === 'client.product-category' && is_string($request->route('path'))) {
                $slug = rawurldecode(basename(rtrim((string) $request->route('path'), '/')));
            }
            $id = DB::table('store_category_translations')->where('slug', $slug)->value('category_id');

            return $id ? ['type' => 'store_category', 'id' => (int) $id] : null;
        }

        if (in_array($routeName, ['store.brands.show', 'client.brand'], true)) {
            $slug = app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class)->resolveBrandSlug($slug);
            $id = DB::table('store_brands')->where('slug', $slug)->value('id');

            return $id ? ['type' => 'store_brand', 'id' => (int) $id] : null;
        }

        return null;
    }
}
