<?php

use Illuminate\Support\Facades\Route;
use Modules\PageBuilder\Http\Controllers\PublicPageController;
use Modules\PageBuilder\Http\Controllers\VvvebAssetController;

Route::get('/page-builder-assets/v7/{path}', [VvvebAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('page-builder.assets.v7');

Route::get('/page-builder-assets/v6/{path}', [VvvebAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('page-builder.assets.v6');

Route::get('/page-builder-assets/v5/{path}', [VvvebAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('page-builder.assets.v5');

Route::get('/page-builder-assets/v4/{path}', [VvvebAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('page-builder.assets.v4');

Route::get('/page-builder-assets/v3/{path}', [VvvebAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('page-builder.assets.v3');

Route::get('/page-builder-assets/{path}', [VvvebAssetController::class, 'show'])
    ->where('path', '.*')
    ->name('page-builder.assets');

// Public Page Builder routes are registered by the legacy URL layer at root paths
// (no /pages prefix, no redirects).
