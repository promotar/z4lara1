<?php

use Illuminate\Support\Facades\Route;
use Modules\Library\Http\Controllers\MediaController;
use Modules\Library\Http\Controllers\PublicController;
use Modules\Library\Http\Middleware\LibraryReadAccess;

Route::middleware(LibraryReadAccess::class)->group(function (): void {
    Route::get('/', [PublicController::class, 'index'])->name('index');
    Route::get('/search', [PublicController::class, 'search'])->name('search');
    Route::get('/media/{path}', [MediaController::class, 'show'])
        ->where('path', '.*')
        ->name('media');

    Route::get('/{book}', [PublicController::class, 'book'])->name('book');
    Route::get('/{book}/{chapter}', [PublicController::class, 'chapter'])->name('chapter');
    Route::get('/{book}/{chapter}/{lesson}', [PublicController::class, 'lesson'])->name('lesson');
});
