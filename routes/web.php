<?php

use Illuminate\Support\Facades\Route;

Route::middleware('browse')->group(function () {
    Route::inertia('/', 'home')->name('home');
});

require __DIR__.'/setup.php';
require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
