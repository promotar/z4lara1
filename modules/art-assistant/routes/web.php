<?php

use Illuminate\Support\Facades\Route;
use Modules\ArtAssistant\Http\Controllers\AssistantController;
use Modules\ArtAssistant\Http\Middleware\EnsureArtist;

Route::middleware(['auth', EnsureArtist::class])->group(function (): void {
    Route::get('/', [AssistantController::class, 'index'])->name('index');
    Route::post('/start', [AssistantController::class, 'start'])->name('start');

    Route::get('/media/{session}/{kind}', [AssistantController::class, 'media'])
        ->where('kind', 'display|thumb|original')
        ->name('media');

    Route::get('/{session}', [AssistantController::class, 'show'])->name('show');
    Route::post('/{session}/upload', [AssistantController::class, 'upload'])->name('upload');
    Route::post('/{session}/crop', [AssistantController::class, 'crop'])->name('crop');
    Route::post('/{session}/confirm', [AssistantController::class, 'confirm'])->name('confirm');
    Route::post('/{session}/step', [AssistantController::class, 'step'])->name('step');
    Route::post('/{session}/back', [AssistantController::class, 'back'])->name('back');
    Route::post('/{session}/suggest', [AssistantController::class, 'suggest'])->name('suggest');
    Route::post('/{session}/price', [AssistantController::class, 'price'])->name('price');
    Route::post('/{session}/submit', [AssistantController::class, 'submit'])->name('submit');
});
