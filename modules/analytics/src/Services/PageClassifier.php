<?php

namespace Modules\Analytics\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PageClassifier
{
    /**
     * @return array{page_type:string, subject_id:?string}
     */
    public function classify(Request $request): array
    {
        $route = $request->route();
        $routeName = $route !== null ? (string) ($route->getName() ?? '') : '';
        $path = $request->path() === '/' ? '/' : '/'.ltrim($request->path(), '/');
        $lowerRoute = mb_strtolower($routeName);
        $lowerPath = mb_strtolower($path);

        $type = 'page';

        if ($path === '/' || $lowerRoute === 'front.home') {
            $type = 'home';
        } elseif (str_contains($lowerRoute, 'brand') || $lowerPath === '/brands' || str_starts_with($lowerPath, '/brand/')) {
            $type = 'brand';
        } elseif (str_contains($lowerRoute, 'categor') || str_starts_with($lowerPath, '/product-category/') || str_starts_with($lowerPath, '/category/')) {
            $type = 'category';
        } elseif (in_array($lowerPath, ['/shop', '/store'], true) || in_array($lowerRoute, ['store.index', 'client.shop', 'store.search'], true)) {
            $type = 'store';
        } elseif (str_contains($lowerRoute, 'product') || str_starts_with($lowerPath, '/product/') || str_starts_with($lowerPath, '/shop/')) {
            $type = 'product';
        } elseif (str_starts_with($lowerPath, '/blog')) {
            if ($lowerPath === '/blog' || in_array($lowerRoute, ['blog.index', 'client.blog-ar', 'client.blog-magazine-ar'], true)) {
                $type = 'blog';
            } elseif (str_starts_with($lowerPath, '/blog/category/')) {
                $type = 'category';
            } elseif (str_starts_with($lowerPath, '/blog/tag/') || str_starts_with($lowerPath, '/blog/search')) {
                $type = 'blog';
            } else {
                $type = 'post';
            }
        } elseif (in_array($lowerRoute, ['blog.show', 'client.blog-post'], true)) {
            $type = 'post';
        }

        if ($type === 'page' && $path !== '/') {
            // Imported/custom original URLs may resolve through client_urls
            // (for example /istatieh-services/... articles or custom product
            // paths). Reading the same registry keeps classification accurate
            // for every site without hard-coding URL patterns.
            try {
                if (Schema::hasTable('client_urls')) {
                    $cleanPath = '/'.ltrim(rawurldecode($request->path()), '/');
                    $entityType = DB::table('client_urls')
                        ->where('is_active', 1)
                        ->where(function ($query) use ($cleanPath): void {
                            $query->where('path', $cleanPath)
                                ->orWhere('path', rtrim($cleanPath, '/').'/')
                                ->orWhere('path', '/'.ltrim($cleanPath, '/'));
                        })
                        ->value('entity_type');
                    if (is_string($entityType)) {
                        $type = match ($entityType) {
                            'post' => 'post',
                            'product' => 'product',
                            'category', 'product_category' => 'category',
                            'brand' => 'brand',
                            default => 'page',
                        };
                    }
                }
            } catch (\Throwable) {
            }
        }

        $subjectId = null;
        if ($route !== null) {
            $parameters = $route->parameters();
            foreach (['product', 'post', 'category', 'brand', 'slug', 'id', 'path'] as $key) {
                if (isset($parameters[$key]) && is_scalar($parameters[$key])) {
                    $subjectId = mb_substr((string) $parameters[$key], 0, 100, 'UTF-8');
                    break;
                }
            }
        }

        return [
            'page_type' => $type,
            'subject_id' => $subjectId,
        ];
    }

    /** @return list<string> */
    public function availableTypes(): array
    {
        return ['home', 'product', 'category', 'brand', 'post', 'page', 'blog', 'store', 'other'];
    }

    public function label(string $type): string
    {
        $key = 'analytics::admin.page_type_'.$type;
        $translated = __($key);

        return $translated === $key ? ucfirst($type) : (string) $translated;
    }
}
