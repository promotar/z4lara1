<?php

use Illuminate\Support\Facades\Route;
use Modules\ContentApi\Http\Controllers\Api\ResourceController;

// All routes in this file are loaded by the platform under the API prefix,
// with ContentApi\ContentApiServiceProvider declaring v1/content.
Route::get('/', [ResourceController::class, 'meta'])->name('meta');
Route::get('/openapi.json', [ResourceController::class, 'openapi'])->name('openapi');

Route::get('/{resource}/export', [ResourceController::class, 'export'])
    ->where('resource', '[a-z0-9-]+')->name('export');
Route::post('/{resource}/{id}/restore', [ResourceController::class, 'restore'])
    ->where('resource', '[a-z0-9-]+')->where('id', '[^/]+')->name('restore');
Route::post('/{resource}/{id}/media', [ResourceController::class, 'uploadMedia'])
    ->where('resource', '[a-z0-9-]+')->where('id', '[^/]+')->name('media.store');
Route::delete('/{resource}/{id}/media/{mediaId}', [ResourceController::class, 'deleteMedia'])
    ->where('resource', '[a-z0-9-]+')->where('id', '[^/]+')->where('mediaId', '[^/]+')->name('media.destroy');

Route::get('/{resource}', [ResourceController::class, 'index'])
    ->where('resource', '[a-z0-9-]+')->name('index');
Route::post('/{resource}', [ResourceController::class, 'store'])
    ->where('resource', '[a-z0-9-]+')->name('store');
Route::get('/{resource}/{id}', [ResourceController::class, 'show'])
    ->where('resource', '[a-z0-9-]+')->where('id', '[^/]+')->name('show');
Route::match(['patch', 'put'], '/{resource}/{id}', [ResourceController::class, 'update'])
    ->where('resource', '[a-z0-9-]+')->where('id', '[^/]+')->name('update');
Route::delete('/{resource}/{id}', [ResourceController::class, 'destroy'])
    ->where('resource', '[a-z0-9-]+')->where('id', '[^/]+')->name('destroy');
