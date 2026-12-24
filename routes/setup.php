<?php

use App\Http\Controllers\Setup\AdminAccountController;
use App\Http\Controllers\Setup\DatabaseController;
use App\Http\Controllers\Setup\PreferencesController;
use App\Http\Controllers\Setup\SetupController;
use Illuminate\Support\Facades\Route;

Route::prefix('setup')->name('setup.')->group(function () {
    Route::get('/', SetupController::class)->name('show');

    Route::get('database', [DatabaseController::class, 'edit'])->name('database');
    Route::post('database/test', [DatabaseController::class, 'test'])->name('database.test');
    Route::put('database', [DatabaseController::class, 'update'])->name('database.update');

    Route::get('admin', [AdminAccountController::class, 'create'])->name('admin');
    Route::post('admin', [AdminAccountController::class, 'store'])->name('admin.store');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('preferences', [PreferencesController::class, 'edit'])->name('preferences');
        Route::put('preferences', [PreferencesController::class, 'update'])->name('preferences.update');
    });
});
