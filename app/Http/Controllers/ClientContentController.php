<?php

namespace App\Http\Controllers;

use App\Platform\Client\UrlRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Blog\Http\Controllers\BlogController;
use Modules\PageBuilder\Http\Controllers\PublicPageController;
use Modules\Store\Http\Storefront\Controllers\ProductDetailController;
use Modules\Store\Http\Storefront\Controllers\StorefrontController;

/**
 * Resolves registered legacy/clean URLs directly to platform content.
 * Every resolved URL is served with HTTP 200 (never redirected).
 */
final class ClientContentController extends Controller
{
    public function __construct(private readonly UrlRegistry $urls) {}

    public function resolve(Request $request, string $path): View|Response
    {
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
            abort(404);
        }

        return match ((string) $row->entity_type) {
            'post' => $this->post($row),
            'page' => $this->page($row),
            'product' => $this->product($request, $row),
            'product_category', 'product_cat' => $this->productCategory($request, $row),
            'brand', 'product_brand' => $this->brand($request, $row),
            default => abort(404),
        };
    }

    private function post(object $row): View|Response
    {
        $post = DB::table('blog_posts')
            ->where('id', (int) $row->entity_id)
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->first();

        abort_if($post === null, 404);

        $slug = (string) $post->slug;
        $locale = app()->getLocale();
        try {
            $defaultLocale = app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
            if ($locale !== $defaultLocale) {
                $translation = DB::table('blog_post_translations')
                    ->where('post_id', (int) $post->id)
                    ->where('locale', $locale)
                    ->first();
                if ($translation && filled($translation->slug)) {
                    $slug = (string) $translation->slug;
                }
            }
        } catch (\Throwable) {
        }

        // Present the legacy URL as the Blog single route so the existing SEO
        // contributors and metadata overrides apply to this direct 200 page.
        $route = request()->route();
        if ($route !== null) {
            $route->name('blog.show');
            $route->setParameter('slug', $slug);
        }

        return app(BlogController::class)->show($slug);
    }

    private function page(object $row): View|Response
    {
        $page = DB::table('platform_pages')
            ->where('id', (int) $row->entity_id)
            ->where('content_type', 'page')
            ->where('status', 'published')
            ->first();

        abort_if($page === null, 404);

        return app(PublicPageController::class)->show((string) $page->slug);
    }

    private function product(Request $request, object $row): View|Response
    {
        $meta = json_decode((string) ($row->meta ?? '{}'), true) ?: [];
        $slug = trim((string) ($meta['slug'] ?? ''));

        if ($slug === '') {
            $slug = basename((string) $row->path);
        }

        return app(ProductDetailController::class)($request, $slug);
    }

    private function productCategory(Request $request, object $row): View
    {
        $meta = json_decode((string) ($row->meta ?? '{}'), true) ?: [];
        $slug = trim((string) ($meta['slug'] ?? ''));
        if ($slug === '') {
            $slug = basename((string) $row->path);
        }

        return app(StorefrontController::class)->category($request, $slug);
    }

    private function brand(Request $request, object $row): View
    {
        $meta = json_decode((string) ($row->meta ?? '{}'), true) ?: [];
        $slug = trim((string) ($meta['slug'] ?? ''));
        if ($slug === '') {
            $slug = basename((string) $row->path);
        }

        return app(StorefrontController::class)->brand($request, $slug);
    }
}
