<?php

use App\Models\User;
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
