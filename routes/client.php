<?php

use App\Http\Controllers\ClientContentController;
use App\Platform\Core\Services\SettingsRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Blog\Http\Controllers\BlogController;
use Modules\PageBuilder\Http\Controllers\PublicPageController;
use Modules\Store\Http\Storefront\Controllers\ProductDetailController;
use Modules\Store\Http\Storefront\Controllers\ProductQuickViewController;
use Modules\Store\Http\Storefront\Controllers\StorefrontController;

/*
|--------------------------------------------------------------------------
| Legacy public URL routes
|--------------------------------------------------------------------------
| Pages live at root paths without /pages. A single dynamic resolver handles
| imported legacy article/product URLs directly with HTTP 200 (no redirects).
*/

$reservedSlugs = [
    'admin', 'api', 'login', 'logout', 'register', 'forgot-password', 'reset-password',
    'verify-email', 'confirm-password', 'password', 'account', 'dashboard', 'profile',
    'install', 'up', 'locale', 'storage', 'build', 'vendor', 'livewire', 'platform',
    'page-builder-assets', 'sitemap', 'robots', 'feed', 'llms', 'blog', 'store',
    'cart', 'checkout', 'shop', 'product', 'brand', 'brands', 'product-category', 'category',
    'tag', 'search', 'writer', 'pages', 'page', 'en', 'ar',
];

$pageHandler = function (Request $request, string $slug) use ($reservedSlugs) {
    $slug = rawurldecode($slug);
    $lower = strtolower($slug);

    if (in_array($lower, $reservedSlugs, true)) {
        abort(404);
    }

    // Never expose the active front page at a second slug.
    $front = (string) (app(SettingsRepository::class)->values()['front_page.front_page'] ?? '');
    if ($front === 'platform-page:'.$slug) {
        abort(404);
    }

    try {
        $pageRow = \Illuminate\Support\Facades\DB::table('platform_pages')
            ->where('slug', $slug)->where('content_type', 'page')->first();
        if ($pageRow !== null) {
            $registryRows = app(\App\Platform\Client\UrlRegistry::class)->activeFor('page', (int) $pageRow->id);
            if ($registryRows !== []) {
                $registeredPath = app(\App\Platform\Client\UrlRegistry::class)->normalize((string) $registryRows[0]->path);
                if ($registeredPath !== '/'.$slug) {
                    abort(404);
                }
            }
        }
    } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
        throw $exception;
    } catch (\Throwable) {
    }

    return app(PublicPageController::class)->show($slug);
};

// Legacy storefront/article archive paths served directly with HTTP 200.
Route::get('/shop', [StorefrontController::class, 'index'])->name('client.shop');
Route::get('/shop/products/{slug}/quick-view', ProductQuickViewController::class)->where('slug', '[^/]+')->name('client.product-quick-view');
Route::get('/shop/products/{slug}', ProductDetailController::class)->where('slug', '[^/]+')->name('client.product-short');
Route::get('/product/{slug}', ProductDetailController::class)->where('slug', '[^/]+')->name('client.product');
Route::get('/product-category/{path}', function (Request $request, string $path) {
    return app(StorefrontController::class)->category($request, basename(rtrim($path, '/')));
})->where('path', '.*')->name('client.product-category');
Route::get('/brand/{slug}', function (Request $request, string $slug) {
    return app(StorefrontController::class)->brand($request, $slug);
})->where('slug', '[^/]+')->name('client.brand');
Route::get('/brands', function (Request $request) {
    return app(StorefrontController::class)->brandsIndex($request);
})->name('client.brands');
Route::get('/category/{slug}', function (Request $request, string $slug) {
    return app(BlogController::class)->category($slug);
})->where('slug', '[^/]+')->name('client.blog-category');
Route::get('/اخبارنا', [BlogController::class, 'index'])->name('client.blog-ar');
Route::get('/مجلتنا', [BlogController::class, 'index'])->name('client.blog-magazine-ar');

// Clean root URL for Page Builder pages (keeps internal route name pages.show).
Route::get('/{slug}', $pageHandler)->where('slug', '[^/]+')->name('pages.show');

// Dynamic resolver for imported legacy article/product/category/brand URLs.
Route::get('/{path}', [ClientContentController::class, 'resolve'])
    ->where('path', '.*')
    ->name('client.resolve');
