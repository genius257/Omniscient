<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->markSetupIncomplete();
});

test('admin step can be rendered', function () {
    $response = $this->get(route('setup.admin'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('setup/admin'));
});

test('admin step creates the admin account and signs it in', function () {
    $response = $this->post(route('setup.admin.store'), [
        'name' => 'Admin',
        'email' => 'admin@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertRedirectToRoute('setup.preferences');
    $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
    expect($admin->role)->toBe(Role::Admin);
    $this->assertAuthenticatedAs($admin);
});

test('the admin can sign in with the email address as typed in setup', function () {
    $this->post(route('setup.admin.store'), [
        'name' => 'Admin',
        'email' => 'Admin@Example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);
    auth()->logout();

    $this->post(route('login.store'), ['email' => 'Admin@Example.com', 'password' => 'password']);

    $this->assertAuthenticated();
});

test('admin step requires a name, an email address and a confirmed password', function () {
    $response = $this->post(route('setup.admin.store'), [
        'password' => 'password',
        'password_confirmation' => 'different',
    ]);

    $response->assertSessionHasErrors(['name', 'email', 'password']);
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
});

describe('once an admin exists', function () {
    beforeEach(function () {
        User::factory()->admin()->create();
    });

    test('admin step redirects to the preferences step', function () {
        $response = $this->get(route('setup.admin'));

        $response->assertRedirectToRoute('setup.preferences');
    });

    test('admin step does not create a second admin', function () {
        $response = $this->post(route('setup.admin.store'), [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirectToRoute('setup.preferences');
        $this->assertDatabaseMissing('users', ['email' => 'intruder@example.com']);
        $this->assertGuest();
    });
});
