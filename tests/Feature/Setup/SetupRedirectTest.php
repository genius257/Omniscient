<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

describe('while setup is unfinished', function () {
    beforeEach(function () {
        $this->markSetupIncomplete();
    });

    test('pages redirect to setup', function () {
        $response = $this->get(route('home'));

        $response->assertRedirectToRoute('setup.show');
    });

    test('setup starts at the database step when no admin exists', function () {
        $response = $this->get(route('setup.show'));

        $response->assertRedirectToRoute('setup.database');
    });

    test('setup continues at the preferences step once an admin exists', function () {
        User::factory()->admin()->create();

        $response = $this->get(route('setup.show'));

        $response->assertRedirectToRoute('setup.preferences');
    });

    test('login redirects to setup while no admin exists', function () {
        $response = $this->get(route('login'));

        $response->assertRedirectToRoute('setup.show');
    });

    test('the admin can sign in once the admin account exists', function () {
        $admin = User::factory()->admin()->create();

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/login'));
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($admin);
    });
});

describe('after setup', function () {
    test('setup routes return 404', function (string $method, string $routeName) {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->call($method, route($routeName));

        $response->assertNotFound();
    })->with([
        'setup' => ['GET', 'setup.show'],
        'database step' => ['GET', 'setup.database'],
        'database test' => ['POST', 'setup.database.test'],
        'database update' => ['PUT', 'setup.database.update'],
        'admin step' => ['GET', 'setup.admin'],
        'admin store' => ['POST', 'setup.admin.store'],
        'preferences step' => ['GET', 'setup.preferences'],
        'preferences update' => ['PUT', 'setup.preferences.update'],
    ]);
});
