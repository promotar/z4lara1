<?php

use Illuminate\Support\Facades\Route;
use Modules\Chat\Http\Controllers\Admin\ChatAdminController;
use Modules\Chat\Http\Controllers\Admin\SourceController;

Route::get('/', [ChatAdminController::class, 'index'])->name('index');
Route::post('/', [ChatAdminController::class, 'update'])->name('update');
Route::post('/test', [ChatAdminController::class, 'test'])->name('test');
Route::post('/sync-content', [ChatAdminController::class, 'syncContent'])->name('sync-content');

Route::get('/sources', [SourceController::class, 'index'])->name('sources.index');
Route::get('/sources/create', [SourceController::class, 'create'])->name('sources.create');
Route::post('/sources', [SourceController::class, 'store'])->name('sources.store');
Route::post('/sources/reindex', [SourceController::class, 'reindexAll'])->name('sources.reindex');
Route::get('/sources/{source}/edit', [SourceController::class, 'edit'])->name('sources.edit');
Route::put('/sources/{source}', [SourceController::class, 'update'])->name('sources.update');
Route::delete('/sources/{source}', [SourceController::class, 'destroy'])->name('sources.destroy');
Route::post('/sources/{source}/refetch', [SourceController::class, 'refetch'])->name('sources.refetch');
