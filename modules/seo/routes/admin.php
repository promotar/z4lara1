<?php

use Illuminate\Support\Facades\Route;
use Modules\Seo\Http\Controllers\Admin\AuditController;
use Modules\Seo\Http\Controllers\Admin\ContentMetaController;
use Modules\Seo\Http\Controllers\Admin\DashboardController;
use Modules\Seo\Http\Controllers\Admin\HeaderSnippetsController;
use Modules\Seo\Http\Controllers\Admin\MediaPickerController;
use Modules\Seo\Http\Controllers\Admin\ModulesController;
use Modules\Seo\Http\Controllers\Admin\RedirectsController;
use Modules\Seo\Http\Controllers\Admin\SchemasController;
use Modules\Seo\Http\Controllers\Admin\SettingsController;
use Modules\Seo\Http\Controllers\Admin\SitemapController;

Route::get('/', DashboardController::class)->name('dashboard');

Route::get('/settings', [SettingsController::class, 'edit'])
    ->middleware('permission:seo.settings')
    ->name('settings.edit');
Route::patch('/settings', [SettingsController::class, 'update'])
    ->middleware('permission:seo.settings')
    ->name('settings.update');

Route::get('/modules', [ModulesController::class, 'index'])
    ->middleware('permission:seo.settings')
    ->name('modules.index');
Route::put('/modules', [ModulesController::class, 'update'])
    ->middleware('permission:seo.settings')
    ->name('modules.update');

Route::get('/media', [MediaPickerController::class, 'index'])
    ->middleware('permission:seo.settings')
    ->name('media.index');
Route::post('/media', [MediaPickerController::class, 'store'])
    ->middleware('permission:seo.settings')
    ->name('media.store');

Route::get('/sitemap', [SitemapController::class, 'index'])
    ->middleware('permission:seo.sitemap')
    ->name('sitemap.index');
Route::patch('/sitemap', [SitemapController::class, 'update'])
    ->middleware('permission:seo.sitemap')
    ->name('sitemap.update');
Route::post('/sitemap/generate', [SitemapController::class, 'generate'])
    ->middleware('permission:seo.sitemap')
    ->name('sitemap.generate');
Route::post('/sitemap/validate', [SitemapController::class, 'validate'])
    ->middleware('permission:seo.sitemap')
    ->name('sitemap.validate');

Route::get('/redirects', [RedirectsController::class, 'index'])
    ->middleware('permission:seo.redirects')
    ->name('redirects.index');
Route::get('/redirects/create', [RedirectsController::class, 'create'])
    ->middleware('permission:seo.redirects')
    ->name('redirects.create');
Route::post('/redirects', [RedirectsController::class, 'store'])
    ->middleware('permission:seo.redirects')
    ->name('redirects.store');
Route::get('/redirects/{redirect}/edit', [RedirectsController::class, 'edit'])
    ->middleware('permission:seo.redirects')
    ->name('redirects.edit');
Route::patch('/redirects/{redirect}', [RedirectsController::class, 'update'])
    ->middleware('permission:seo.redirects')
    ->name('redirects.update');
Route::patch('/redirects/{redirect}/toggle', [RedirectsController::class, 'toggle'])
    ->middleware('permission:seo.redirects')
    ->name('redirects.toggle');
Route::delete('/redirects/{redirect}', [RedirectsController::class, 'destroy'])
    ->middleware('permission:seo.redirects')
    ->name('redirects.destroy');

Route::get('/audit', [AuditController::class, 'index'])
    ->middleware('permission:seo.audit')
    ->name('audit.index');
Route::post('/audit/run', [AuditController::class, 'run'])
    ->middleware('permission:seo.audit')
    ->name('audit.run');
Route::patch('/audit/{issue}/resolve', [AuditController::class, 'resolve'])
    ->middleware('permission:seo.audit')
    ->name('audit.resolve');

Route::get('/meta/{type}/{id}', [ContentMetaController::class, 'show'])
    ->where('type', '[a-z0-9_\-]+')
    ->whereNumber('id')
    ->middleware('permission:seo.settings')
    ->name('meta.show');
Route::post('/meta/{type}/{id}', [ContentMetaController::class, 'save'])
    ->where('type', '[a-z0-9_\-]+')
    ->whereNumber('id')
    ->middleware('permission:seo.settings')
    ->name('meta.save');

Route::get('/schemas', [SchemasController::class, 'index'])
    ->middleware('permission:seo.settings')
    ->name('schemas.index');
Route::get('/schemas/create', [SchemasController::class, 'create'])
    ->middleware('permission:seo.settings')
    ->name('schemas.create');
Route::post('/schemas', [SchemasController::class, 'store'])
    ->middleware('permission:seo.settings')
    ->name('schemas.store');
Route::post('/schemas/preview', [SchemasController::class, 'preview'])
    ->middleware('permission:seo.settings')
    ->name('schemas.preview');
Route::get('/schemas/{schema}/edit', [SchemasController::class, 'edit'])
    ->whereNumber('schema')
    ->middleware('permission:seo.settings')
    ->name('schemas.edit');
Route::put('/schemas/{schema}', [SchemasController::class, 'update'])
    ->whereNumber('schema')
    ->middleware('permission:seo.settings')
    ->name('schemas.update');
Route::delete('/schemas/{schema}', [SchemasController::class, 'destroy'])
    ->whereNumber('schema')
    ->middleware('permission:seo.settings')
    ->name('schemas.destroy');

Route::get('/header-snippets', [HeaderSnippetsController::class, 'index'])
    ->middleware('permission:seo.settings')
    ->name('header-snippets.index');
Route::get('/header-snippets/create', [HeaderSnippetsController::class, 'create'])
    ->middleware('permission:seo.settings')
    ->name('header-snippets.create');
Route::post('/header-snippets', [HeaderSnippetsController::class, 'store'])
    ->middleware('permission:seo.settings')
    ->name('header-snippets.store');
Route::get('/header-snippets/pages', [HeaderSnippetsController::class, 'pages'])
    ->middleware('permission:seo.settings')
    ->name('header-snippets.pages');
Route::get('/header-snippets/{snippet}/edit', [HeaderSnippetsController::class, 'edit'])
    ->whereNumber('snippet')
    ->middleware('permission:seo.settings')
    ->name('header-snippets.edit');
Route::patch('/header-snippets/{snippet}', [HeaderSnippetsController::class, 'update'])
    ->whereNumber('snippet')
    ->middleware('permission:seo.settings')
    ->name('header-snippets.update');
Route::patch('/header-snippets/{snippet}/toggle', [HeaderSnippetsController::class, 'toggle'])
    ->whereNumber('snippet')
    ->middleware('permission:seo.settings')
    ->name('header-snippets.toggle');
Route::delete('/header-snippets/{snippet}', [HeaderSnippetsController::class, 'destroy'])
    ->whereNumber('snippet')
    ->middleware('permission:seo.settings')
    ->name('header-snippets.destroy');
