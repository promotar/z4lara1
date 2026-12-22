<?php

use Illuminate\Support\Facades\Route;
use Modules\ContentApi\Http\Controllers\Admin\AdminController;

Route::get('/', [AdminController::class, 'index'])->name('index');
Route::post('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
Route::post('/tokens', [AdminController::class, 'storeToken'])->name('tokens.store');
Route::post('/tokens/{token}/revoke', [AdminController::class, 'revokeToken'])->whereNumber('token')->name('tokens.revoke');
Route::delete('/tokens/{token}', [AdminController::class, 'destroyToken'])->whereNumber('token')->name('tokens.destroy');
