<?php

use Illuminate\Support\Facades\Route;
use Modules\ArtAssistant\Http\Controllers\Admin\AssistantAdminController;

Route::get('/', [AssistantAdminController::class, 'index'])->name('index');
Route::post('/settings', [AssistantAdminController::class, 'update'])->name('settings.update');
Route::post('/test', [AssistantAdminController::class, 'test'])->name('test');
Route::get('/sessions', [AssistantAdminController::class, 'sessions'])->name('sessions');
Route::get('/sessions/{session}', [AssistantAdminController::class, 'showSession'])->name('sessions.show');
