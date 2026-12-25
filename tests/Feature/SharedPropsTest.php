<?php

use App\Enums\LibraryType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('pages receive the version and a bug report link that names it', function () {
    config(['omniscient.version' => '1.4.0']);

    $response = $this->get(route('login'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('app.version', '1.4.0')
        ->where('app.repositoryUrl', 'https://github.com/genius257/Omniscient')
        ->where('app.bugReportUrl', 'https://github.com/genius257/Omniscient/issues/new?template=bug_report.yml&version=1.4.0'),
    );
});

test('pages tell guests they are not admins', function () {
    $response = $this->get(route('login'));

    $response->assertInertia(fn (Assert $page) => $page->where('auth.isAdmin', false));
});

test('pages tell signed-in users whether they are admins', function (User $user, bool $isAdmin) {
    $response = $this->actingAs($user)->get(route('profile.edit'));

    $response->assertInertia(fn (Assert $page) => $page->where('auth.isAdmin', $isAdmin));
})->with([
    'admin' => [fn () => User::factory()->admin()->create(), true],
    'user' => [fn () => User::factory()->create(), false],
]);

test('pages list the libraries the viewer may browse for the sidebar, naming the server of shared titles', function () {
    $attic = MediaServer::factory()->create(['name' => 'Attic']);
    $den = MediaServer::factory()->create(['name' => 'Den']);
    $denMovies = Library::factory()->for($den)->create(['title' => 'Movies']);
    $atticMovies = Library::factory()->for($attic)->create(['title' => 'Movies']);
    $music = Library::factory()->for($attic)->ofType(LibraryType::Music)->create(['title' => 'Music', 'minimum_role' => MinimumRole::User]);
    Library::factory()->for($attic)->create(['title' => 'Admin Picks', 'minimum_role' => MinimumRole::Admin]);
    Library::factory()->for($attic)->create(['title' => 'Home Videos', 'sync_enabled' => false]);

    $response = $this->actingAs(User::factory()->create())->get(route('profile.edit'));

    $response->assertInertia(fn (Assert $page) => $page->where('navLibraries', [
        ['id' => $atticMovies->id, 'title' => 'Movies (Attic)', 'type' => 'movie', 'href' => "/libraries/{$atticMovies->id}"],
        ['id' => $denMovies->id, 'title' => 'Movies (Den)', 'type' => 'movie', 'href' => "/libraries/{$denMovies->id}"],
        ['id' => $music->id, 'title' => 'Music', 'type' => 'music', 'href' => "/libraries/{$music->id}"],
    ]));
});

test('pages list no libraries for guests unless guest browsing is on', function (bool $guestBrowsing, int $count) {
    app(Settings::class)->setGuestBrowsing($guestBrowsing);
    Library::factory()->create(['title' => 'Movies']);
    Library::factory()->create(['title' => 'Members Only', 'minimum_role' => MinimumRole::User]);

    $response = $this->get(route('login'));

    $response->assertInertia(fn (Assert $page) => $page->count('navLibraries', $count));
})->with([
    'guest browsing off' => [false, 0],
    'guest browsing on' => [true, 1],
]);

test('pages list no libraries before setup is finished', function () {
    app(Settings::class)->setGuestBrowsing(true);
    Library::factory()->create();
    $this->markSetupIncomplete();

    $response = $this->get(route('setup.admin'));

    $response->assertInertia(fn (Assert $page) => $page->component('setup/admin')->where('navLibraries', []));
});
