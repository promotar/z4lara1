<?php

use Illuminate\Support\Facades\Route;
use Modules\QuickContact\Http\Controllers\QuickContactController;

Route::get('/config', [QuickContactController::class, 'config'])->name('config');
