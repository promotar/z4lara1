<?php

use Illuminate\Support\Facades\Route;
use Modules\Chat\Http\Controllers\ChatController;

Route::get('/bootstrap', [ChatController::class, 'bootstrap'])->name('bootstrap');
Route::post('/message', [ChatController::class, 'message'])
    ->middleware('throttle:60,1')
    ->name('message');

Route::post('/conversation', [ChatController::class, 'conversation'])
    ->middleware('throttle:30,1')
    ->name('conversation');
