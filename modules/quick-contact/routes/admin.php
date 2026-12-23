<?php

use Illuminate\Support\Facades\Route;
use Modules\QuickContact\Http\Controllers\Admin\QuickContactAdminController;

Route::get('/', [QuickContactAdminController::class, 'index'])->name('index');
Route::post('/', [QuickContactAdminController::class, 'update'])->name('update');
