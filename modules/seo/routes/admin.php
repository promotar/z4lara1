<?php
use Illuminate\Support\Facades\Route;
use Modules\Seo\Http\Controllers\Admin\AuditController;
use Modules\Seo\Http\Controllers\Admin\ContentMetaController;
use Modules\Seo\Http\Controllers\Admin\SeoCenterController;
use Modules\Seo\Http\Controllers\Admin\HeaderSnippetsController;
use Modules\Seo\Http\Controllers\Admin\MediaPickerController;
use Modules\Seo\Http\Controllers\Admin\ModulesController;
use Modules\Seo\Http\Controllers\Admin\RedirectsController;
use Modules\Seo\Http\Controllers\Admin\SchemasController;
use Modules\Seo\Http\Controllers\Admin\SettingsController;
use Modules\Seo\Http\Controllers\Admin\SitemapController;
use Modules\Seo\Analytics\Http\Controllers\Admin\AnalyticsAdminController;
use Modules\Seo\Analytics\Http\Controllers\Admin\GoogleBusinessController;

Route::prefix('seo')->name('seo.')->middleware('permission:seo.view')->group(function (): void {
    Route::get('/', SeoCenterController::class)->name('dashboard');

    Route::get('/settings', static fn () => redirect()->route('admin.plugins.seo.dashboard', ['tab' => 'general']))
        ->middleware('permission:seo.settings')
        ->name('settings.edit');
    Route::get('/settings/export', [SettingsController::class, 'export'])
        ->middleware('permission:seo.settings')
        ->name('settings.export');
    Route::post('/settings/import', [SettingsController::class, 'import'])
        ->middleware('permission:seo.settings')
        ->name('settings.import');
    Route::patch('/settings', [SettingsController::class, 'update'])
        ->middleware('permission:seo.settings')
        ->name('settings.update');

    Route::get('/modules', static fn () => redirect()->route('admin.plugins.seo.dashboard', ['tab' => 'modules']))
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

    Route::get('/sitemap', static fn () => redirect()->route('admin.plugins.seo.dashboard', ['tab' => 'sitemap']))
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

    Route::get('/redirects', static fn () => redirect()->route('admin.plugins.seo.dashboard', ['tab' => 'redirects']))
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

    Route::get('/audit', static fn () => redirect()->route('admin.plugins.seo.dashboard', ['tab' => 'audit']))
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

    Route::get('/schemas', static fn () => redirect()->route('admin.plugins.seo.dashboard', ['tab' => 'schemas']))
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
    Route::match(['PUT', 'PATCH'], '/schemas/{schema}', [SchemasController::class, 'update'])
        ->whereNumber('schema')
        ->middleware('permission:seo.settings')
        ->name('schemas.update');
    Route::delete('/schemas/{schema}', [SchemasController::class, 'destroy'])
        ->whereNumber('schema')
        ->middleware('permission:seo.settings')
        ->name('schemas.destroy');

    Route::get('/header-snippets', static fn () => redirect()->route('admin.plugins.seo.dashboard', ['tab' => 'snippets']))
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
});

Route::prefix('analytics')->name('analytics.')->middleware('permission:analytics.manage')->group(function (): void {
    Route::get('/', [AnalyticsAdminController::class, 'index'])->name('index');
    Route::post('/settings', [AnalyticsAdminController::class, 'updateSettings'])->name('settings.update');
    Route::get('/export', [AnalyticsAdminController::class, 'export'])->name('export');

    Route::prefix('google-business')->name('gbp.')->group(function (): void {
        Route::get('/', [GoogleBusinessController::class, 'index'])->name('index');
        Route::get('/guide', [GoogleBusinessController::class, 'guide'])->name('guide');
        Route::get('/guide/image/{image}', [GoogleBusinessController::class, 'guideImage'])->name('guide.image');
        Route::post('/settings', [GoogleBusinessController::class, 'updateSettings'])->name('settings.update');
        Route::get('/connect', [GoogleBusinessController::class, 'connect'])->name('connect');
        Route::get('/callback', [GoogleBusinessController::class, 'callback'])->name('callback');
        Route::post('/disconnect', [GoogleBusinessController::class, 'disconnect'])->name('disconnect');
        Route::get('/accounts', [GoogleBusinessController::class, 'accounts'])->name('accounts');
        Route::get('/locations', [GoogleBusinessController::class, 'locations'])->name('locations');
        Route::post('/locations', [GoogleBusinessController::class, 'storeLocations'])->name('locations.store');
        Route::post('/locations/{location}/toggle', [GoogleBusinessController::class, 'toggleLocation'])->whereNumber('location')->name('locations.toggle');
        Route::delete('/locations/{location}', [GoogleBusinessController::class, 'destroyLocation'])->whereNumber('location')->name('locations.destroy');
        Route::post('/publish', [GoogleBusinessController::class, 'publish'])->name('publish');
    });
});
