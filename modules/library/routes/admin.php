<?php

use Illuminate\Support\Facades\Route;
use Modules\Library\Http\Controllers\Admin\AdminController;
use Modules\Library\Http\Controllers\Admin\IngestAdminController;

Route::get('/', [AdminController::class, 'index'])->name('index');
Route::get('/docs', [AdminController::class, 'docs'])->name('docs');

Route::get('/ingest', [IngestAdminController::class, 'index'])->name('ingest.index');
Route::post('/ingest', [IngestAdminController::class, 'update'])->name('ingest.update');
Route::post('/ingest/test', [IngestAdminController::class, 'test'])->name('ingest.test');
Route::post('/ingest/test-vector', [IngestAdminController::class, 'testVector'])->name('ingest.vector');
Route::post('/ingest/run', [IngestAdminController::class, 'runQueued'])->name('ingest.run');
Route::post('/ingest/index-all', [IngestAdminController::class, 'indexAll'])->name('ingest.index-all');
Route::post('/ingest/rearchive', [IngestAdminController::class, 'rearchiveAll'])->name('ingest.rearchive');
Route::post('/ingest/normalize-order', [IngestAdminController::class, 'normalizeOrder'])->name('ingest.normalize-order');
Route::get('/ingest/jobs', [IngestAdminController::class, 'jobs'])->name('ingest.jobs');
Route::get('/ingest/jobs/{job}', [IngestAdminController::class, 'showJob'])->name('ingest.jobs.show');
Route::post('/ingest/jobs/{job}/retry', [IngestAdminController::class, 'retryJob'])->name('ingest.jobs.retry');
Route::put('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
Route::post('/api-key', [AdminController::class, 'generateKey'])->name('api-key.generate');
Route::post('/api-key/disable', [AdminController::class, 'disableApi'])->name('api-key.disable');
Route::post('/reindex', [AdminController::class, 'reindex'])->name('reindex');

Route::get('/books', [AdminController::class, 'books'])->name('books.index');
Route::get('/books/create', [AdminController::class, 'createBook'])->name('books.create');
Route::post('/books', [AdminController::class, 'storeBook'])->name('books.store');
Route::get('/books/{book}/edit', [AdminController::class, 'editBook'])->name('books.edit');
Route::put('/books/{book}', [AdminController::class, 'updateBook'])->name('books.update');
Route::get('/books/{book}', [AdminController::class, 'showBook'])->name('books.show');

Route::get('/books/{book}/chapters/create', [AdminController::class, 'createChapter'])->name('chapters.create');
Route::post('/books/{book}/chapters', [AdminController::class, 'storeChapter'])->name('chapters.store');
Route::get('/chapters/{chapter}/edit', [AdminController::class, 'editChapter'])->name('chapters.edit');
Route::put('/chapters/{chapter}', [AdminController::class, 'updateChapter'])->name('chapters.update');
Route::get('/chapters/{chapter}', [AdminController::class, 'showChapter'])->name('chapters.show');

Route::get('/chapters/{chapter}/lessons/create', [AdminController::class, 'createLesson'])->name('lessons.create');
Route::post('/chapters/{chapter}/lessons', [AdminController::class, 'storeLesson'])->name('lessons.store');
Route::get('/lessons/{lesson}/edit', [AdminController::class, 'editLesson'])->name('lessons.edit');
Route::put('/lessons/{lesson}', [AdminController::class, 'updateLesson'])->name('lessons.update');
