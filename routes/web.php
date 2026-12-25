<?php

use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::middleware('browse')->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::get('artwork/{mediaItem}/{kind}', ArtworkController::class)->whereIn('kind', ['thumb', 'art'])->name('artwork');
});

require __DIR__.'/setup.php';
require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
