<?php

use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\Catalog\ItemController;
use App\Http\Controllers\Catalog\LibraryController;
use App\Http\Controllers\Catalog\PeopleController;
use App\Http\Controllers\Catalog\SavedViewController;
use App\Http\Controllers\Catalog\SearchController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PersonArtworkController;
use Illuminate\Support\Facades\Route;

$tabs = ['movies', 'shows', 'episodes', 'artists', 'albums', 'tracks'];

Route::middleware('browse')->group(function () use ($tabs) {
    Route::get('/', HomeController::class)->name('home');

    Route::get('artwork/people/{mediaItemPerson}', PersonArtworkController::class)->whereNumber('mediaItemPerson')->name('artwork.person');
    Route::get('artwork/{mediaItem}/{kind}', ArtworkController::class)->whereIn('kind', ['thumb', 'art'])->name('artwork');

    Route::get('libraries/{library}/{tab?}', [LibraryController::class, 'show'])->whereNumber('library')->whereIn('tab', $tabs)->name('libraries.show');
    Route::get('items/{mediaItem}', [ItemController::class, 'show'])->whereNumber('mediaItem')->name('items.show');
    Route::get('search', [SearchController::class, 'index'])->name('search');
    Route::get('search/suggest', [SearchController::class, 'suggest'])->name('search.suggest');
    Route::get('people/suggest', [PeopleController::class, 'suggest'])->name('people.suggest');
});

Route::middleware('auth')->group(function () use ($tabs) {
    Route::post('libraries/{library}/{tab}/views', [SavedViewController::class, 'store'])->whereNumber('library')->whereIn('tab', $tabs)->name('saved-views.store');
    Route::put('views/{savedView}', [SavedViewController::class, 'update'])->whereNumber('savedView')->name('saved-views.update');
    Route::delete('views/{savedView}', [SavedViewController::class, 'destroy'])->whereNumber('savedView')->name('saved-views.destroy');
});

require __DIR__.'/setup.php';
require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
