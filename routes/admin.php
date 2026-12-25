<?php

use App\Http\Controllers\Admin\DiagnosticsController;
use App\Http\Controllers\Admin\InviteController;
use App\Http\Controllers\Admin\LibraryController;
use App\Http\Controllers\Admin\LinkServerController;
use App\Http\Controllers\Admin\ServerController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SyncController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::redirect('/', '/admin/servers')->name('index');

    Route::get('servers', [ServerController::class, 'index'])->name('servers.index');
    Route::post('servers/{server}/libraries/refresh', [ServerController::class, 'refreshLibraries'])->whereNumber('server')->name('servers.libraries.refresh');
    Route::delete('servers/{server}', [ServerController::class, 'destroy'])->whereNumber('server')->name('servers.destroy');

    // The link flow keeps its state in the session and the page polls while the plex.tv popup writes to it:
    // block() serialises these requests per session so one cannot overwrite another's changes.
    Route::controller(LinkServerController::class)->prefix('servers/link')->name('servers.link')->group(function () {
        Route::get('/', 'show')->block();
        Route::get('plex', 'signIn')->name('.sign-in')->block();
        Route::get('signed-in', 'signedIn')->name('.signed-in');
        Route::post('server', 'chooseServer')->name('.server')->block();
        Route::post('address', 'chooseAddress')->name('.address')->block();
        Route::post('manual', 'manual')->name('.manual')->block();
        Route::post('/', 'store')->name('.store')->block();
        Route::delete('/', 'cancel')->name('.cancel')->block();
    });

    Route::patch('libraries/{library}', [LibraryController::class, 'update'])->name('libraries.update');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::patch('users/{user}/role', [UserController::class, 'updateRole'])->name('users.role.update');
    Route::put('users/{user}/password', [UserController::class, 'updatePassword'])->name('users.password.update');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

    Route::post('invites', [InviteController::class, 'store'])->name('invites.store');
    Route::delete('invites/{invite}', [InviteController::class, 'destroy'])->name('invites.destroy');

    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('sync', [SyncController::class, 'index'])->name('sync.index');
    Route::post('sync', [SyncController::class, 'store'])->name('sync.store');
    Route::post('sync/libraries/{library}', [SyncController::class, 'storeLibrary'])->name('sync.libraries.store');
    Route::put('sync/schedule', [SyncController::class, 'updateSchedule'])->name('sync.schedule.update');

    Route::get('diagnostics', [DiagnosticsController::class, 'index'])->name('diagnostics.index');
    Route::get('diagnostics/search', [DiagnosticsController::class, 'search'])->name('diagnostics.search');
    Route::post('diagnostics/export', [DiagnosticsController::class, 'export'])->name('diagnostics.export');
});
