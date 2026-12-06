<?php

use Illuminate\Support\Facades\Route;
use Modules\ArtInpaChat\Http\ChatController;
use Modules\ArtInpaChat\Http\ChatThrottle;

Route::get('/state', [ChatController::class, 'state'])->name('state');
Route::get('/conversations', [ChatController::class, 'conversations'])->name('conversations');
Route::post('/conversations', [ChatController::class, 'create'])->middleware(ChatThrottle::class.':20,1,art-inpa-chat.create:')->name('create');
Route::patch('/conversations/{chat}', [ChatController::class, 'rename'])->whereUuid('chat')->name('rename');
Route::get('/conversations/{chat}/history', [ChatController::class, 'history'])->whereUuid('chat')->middleware(ChatThrottle::class.':30,1,art-inpa-chat.history:')->name('history');
Route::get('/conversations/{chat}/pending', [ChatController::class, 'pending'])->whereUuid('chat')->name('pending');
Route::post('/messages', [ChatController::class, 'send'])->middleware(ChatThrottle::class.':20,1,art-inpa-chat.messages:')->name('send');
Route::post('/tokens', [ChatController::class, 'tokens'])->middleware(ChatThrottle::class.':60,1,art-inpa-chat.tokens:')->name('tokens');
Route::put('/preferences', [ChatController::class, 'preferences'])->middleware('auth')->name('preferences');
