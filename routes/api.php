<?php

use App\Http\Controllers\PartyController;
use App\Http\Controllers\SongController;
use App\Http\Middleware\EnsureTv;
use Illuminate\Support\Facades\Route;

Route::middleware(EnsureTv::class)->group(function () {
    Route::get('/tv/state', [PartyController::class, 'state']);
    Route::post('/tv/songs/{song}', [SongController::class, 'report']);
});
