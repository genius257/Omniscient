<?php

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
