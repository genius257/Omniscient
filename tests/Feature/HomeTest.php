<?php

use App\Enums\LibraryType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\SyncRun;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to the login page when guest browsing is off', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});

test('guests can visit home when guest browsing is on', function () {
    app(Settings::class)->setGuestBrowsing(true);

    $response = $this->get(route('home'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('home'));
});

test('authenticated users can visit home when guest browsing is off', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('home'));
});

test('tells the viewer that no server is linked yet', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('home'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('serverLinked', false)
        ->where('libraries', []));
});

test('lists the synced libraries the viewer may see, with what they hold and the sync filling them', function () {
    $server = MediaServer::factory()->create();
    $movies = Library::factory()->for($server)->create(['title' => 'Movies', 'item_counts' => ['movie' => 3551], 'last_synced_at' => '2026-12-24 18:30:00']);
    SyncRun::factory()->for($movies)->create();
    $music = Library::factory()->for($server)->ofType(LibraryType::Music)->create(['title' => 'Music', 'minimum_role' => MinimumRole::User]);
    SyncRun::factory()->for($music)->running()->create(['cursor' => ['type' => 'track', 'offset' => 1200, 'step' => 3], 'progress_current' => 1200, 'progress_total' => 34000]);
    Library::factory()->for($server)->create(['title' => 'Admin Picks', 'minimum_role' => MinimumRole::Admin]);
    Library::factory()->for($server)->create(['title' => 'Home Videos', 'sync_enabled' => false]);

    $response = $this->actingAs(User::factory()->create())->get(route('home'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('serverLinked', true)
        ->where('libraries', [
            [
                'id' => $movies->id,
                'title' => 'Movies',
                'type' => 'movie',
                'href' => "/libraries/{$movies->id}",
                'lastSyncedAt' => '2026-12-24T18:30:00+00:00',
                'counts' => [['label' => 'Movies', 'value' => 3551]],
                'activeRun' => null,
            ],
            [
                'id' => $music->id,
                'title' => 'Music',
                'type' => 'music',
                'href' => "/libraries/{$music->id}",
                'lastSyncedAt' => null,
                'counts' => null,
                'activeRun' => ['status' => 'running', 'phaseLabel' => 'Listing tracks', 'progressCurrent' => 1200, 'progressTotal' => 34000],
            ],
        ]));
});

test('shows guests only the libraries open to guests', function () {
    app(Settings::class)->setGuestBrowsing(true);
    $server = MediaServer::factory()->create();
    Library::factory()->for($server)->create(['title' => 'Movies']);
    Library::factory()->for($server)->create(['title' => 'Members Only', 'minimum_role' => MinimumRole::User]);

    $response = $this->get(route('home'));

    $response->assertInertia(fn (Assert $page) => $page->where('libraries.0.title', 'Movies')->count('libraries', 1));
});

test('names the server of libraries that share a title', function () {
    $attic = MediaServer::factory()->create(['name' => 'Attic']);
    $den = MediaServer::factory()->create(['name' => 'Den']);
    Library::factory()->for($den)->create(['title' => 'Movies']);
    Library::factory()->for($attic)->create(['title' => 'Movies']);
    Library::factory()->for($attic)->ofType(LibraryType::Music)->create(['title' => 'Music']);

    $response = $this->actingAs(User::factory()->create())->get(route('home'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('libraries.0.title', 'Movies (Attic)')
        ->where('libraries.1.title', 'Movies (Den)')
        ->where('libraries.2.title', 'Music'));
});
