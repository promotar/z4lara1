<?php

use Illuminate\Support\Facades\Route;
use Modules\Library\Http\Controllers\Api\IngestController;
use Modules\Library\Http\Controllers\Api\QueryController;
use Modules\Library\Http\Controllers\Api\WebhookController;
use Modules\Library\Http\Middleware\LibraryKey;
use Modules\Library\Http\Middleware\LibraryReadAccess;

Route::post('/webhook/transcript', [WebhookController::class, 'transcript'])->middleware(LibraryKey::class)->name('webhook.transcript');
Route::get('/webhook/jobs/{job}', [WebhookController::class, 'status'])->middleware(LibraryKey::class)->name('webhook.status');
Route::post('/webhook/jobs/{job}/retry', [WebhookController::class, 'retry'])->middleware(LibraryKey::class)->name('webhook.retry');

Route::post('/import', [IngestController::class, 'import'])->middleware(LibraryKey::class)->name('import');
Route::post('/books', [IngestController::class, 'upsertBook'])->middleware(LibraryKey::class)->name('books.upsert');
Route::post('/books/{book}/chapters', [IngestController::class, 'upsertChapter'])->middleware(LibraryKey::class)->name('chapters.upsert');
Route::post('/chapters/{chapter}/lessons', [IngestController::class, 'upsertLesson'])->middleware(LibraryKey::class)->name('lessons.upsert');
Route::post('/books/{book}/cover', [IngestController::class, 'cover'])->middleware(LibraryKey::class)->name('books.cover');
Route::post('/lessons/{lesson}/images', [IngestController::class, 'images'])->middleware(LibraryKey::class)->name('lessons.images');

Route::get('/books', [QueryController::class, 'books'])->middleware(LibraryReadAccess::class)->name('books.index');
Route::get('/books/{book}', [QueryController::class, 'book'])->middleware(LibraryReadAccess::class)->name('books.show');
Route::get('/books/{book}/chapters/{chapter}', [QueryController::class, 'chapter'])->middleware(LibraryReadAccess::class)->name('chapters.show');
Route::get('/lessons/{lesson}', [QueryController::class, 'lesson'])->middleware(LibraryReadAccess::class)->name('lessons.show');
Route::get('/search', [QueryController::class, 'search'])->middleware(LibraryReadAccess::class)->name('search');
