<?php

use App\Http\Controllers\HostController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\SongController;
use App\Http\Controllers\UploadController;
use App\Http\Middleware\EnsureGuest;
use App\Http\Middleware\EnsureHost;
use Illuminate\Support\Facades\Route;

Route::get('/join/{code}', [PartyController::class, 'join'])->middleware('throttle:30,1')->name('join');

Route::middleware(EnsureGuest::class)->group(function () {
    Route::get('/', [PartyController::class, 'home'])->name('home');
    Route::get('/display', [PartyController::class, 'display'])->name('display');
    Route::get('/state', [PartyController::class, 'state']);
    Route::get('/photos.zip', [PartyController::class, 'zip'])->name('zip');
    Route::post('/uploads/{upload}/finish', [UploadController::class, 'finish'])->whereUuid('upload');
    Route::post('/uploads/{upload}/{index}', [UploadController::class, 'chunk'])->whereUuid('upload')->whereNumber('index');
    Route::get('/songs/search', [SongController::class, 'search']);
    Route::get('/albums/{album}', [SongController::class, 'album'])->whereNumber('album');
    Route::post('/songs', [SongController::class, 'store']);
});

Route::get('/host', [HostController::class, 'show'])->name('host');
Route::post('/host', [HostController::class, 'login'])->middleware('throttle:6,1');
Route::middleware(EnsureHost::class)->group(function () {
    Route::delete('/host/songs/{song}', [HostController::class, 'dropSong']);
    Route::delete('/host/media/{media}', [HostController::class, 'hideMedia']);
});
