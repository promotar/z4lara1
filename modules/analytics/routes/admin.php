<?php

use Illuminate\Support\Facades\Route;
use Modules\Analytics\Http\Controllers\Admin\AnalyticsAdminController;

Route::get('/', [AnalyticsAdminController::class, 'index'])->name('index');
Route::post('/settings', [AnalyticsAdminController::class, 'updateSettings'])->name('settings.update');
Route::get('/export', [AnalyticsAdminController::class, 'export'])->name('export');
