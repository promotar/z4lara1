<?php

use Illuminate\Support\Facades\Route;
use Modules\ArtInpaChat\Http\AdminController;

Route::get('/', [AdminController::class, 'index'])->name('index');
Route::put('/settings', [AdminController::class, 'settings'])->name('settings');
Route::put('/agents', [AdminController::class, 'agents'])->name('agents');
Route::post('/plans', [AdminController::class, 'plan'])->name('plans.store');
Route::put('/plans/{plan}', [AdminController::class, 'plan'])->whereNumber('plan')->name('plans.update');
Route::put('/users/{user}/plan', [AdminController::class, 'assign'])->whereNumber('user')->name('users.assign');
