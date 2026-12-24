<?php

use App\Enums\RegistrationMode;
use App\Enums\Role;
use App\Models\Invite;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

dataset('unusable invite tokens', [
    'missing token' => fn () => null,
    'unknown token' => fn () => 'not-an-issued-token',
    'expired invite' => function () {
        ['token' => $token] = Invite::issue(User::factory()->admin()->create(), Role::User, 1);
        $this->travel(2)->days();

        return $token;
    },
    'used invite' => function () {
        ['invite' => $invite, 'token' => $token] = Invite::issue(User::factory()->admin()->create(), Role::User, 7);
        $invite->markUsedBy(User::factory()->create());

        return $token;
    },
]);

describe('open registration', function () {
    beforeEach(function () {
        app(Settings::class)->setRegistrationMode(RegistrationMode::Open);
    });

    test('registration screen can be rendered', function () {
        $response = $this->get(route('register'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/register'));
    });

    test('new users can register as regular users', function () {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home', absolute: false));
        $this->assertDatabaseHas('users', ['email' => 'test@example.com', 'role' => Role::User->value]);
    });
});

describe('invite-only registration', function () {
    test('registration screen returns 403 without a usable invite', function (?string $token) {
        $response = $this->get(route('register', ['invite' => $token]));

        $response->assertForbidden();
    })->with('unusable invite tokens');

    test('registration is rejected without a usable invite', function (?string $token) {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'invite' => $token,
        ]);

        $response->assertSessionHasErrors(['email' => 'This invite link is invalid or has expired.']);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    })->with('unusable invite tokens');

    test('registration screen is shown for a valid invite', function () {
        ['token' => $token] = Invite::issue(User::factory()->admin()->create(), Role::User, 7);

        $response = $this->get(route('register', ['invite' => $token]));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('invite', $token),
        );
    });

    test('registering with an invite gives the account the role of the invite', function () {
        ['token' => $token] = Invite::issue(User::factory()->admin()->create(), Role::Admin, 7);

        $response = $this->post(route('register.store'), [
            'name' => 'Invited Admin',
            'email' => 'invited@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'invite' => $token,
        ]);

        $response->assertRedirect(route('home', absolute: false));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'invited@example.com', 'role' => Role::Admin->value]);
    });

    test('an invite can only be used once', function () {
        ['invite' => $invite, 'token' => $token] = Invite::issue(User::factory()->admin()->create(), Role::User, 7);
        $this->post(route('register.store'), [
            'name' => 'First',
            'email' => 'first@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'invite' => $token,
        ]);
        auth()->logout();

        $response = $this->post(route('register.store'), [
            'name' => 'Second',
            'email' => 'second@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'invite' => $token,
        ]);

        $response->assertSessionHasErrors(['email' => 'This invite link is invalid or has expired.']);
        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
        expect($invite->refresh()->used_by)->toBe(User::query()->where('email', 'first@example.com')->value('id'));
    });

    test('a failed registration does not use up the invite', function () {
        ['invite' => $invite, 'token' => $token] = Invite::issue(User::factory()->admin()->create(), Role::User, 7);

        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'not-an-email',
            'password' => 'password',
            'password_confirmation' => 'password',
            'invite' => $token,
        ]);

        expect($invite->refresh()->used_at)->toBeNull();
    });
});

describe('closed registration', function () {
    beforeEach(function () {
        app(Settings::class)->setRegistrationMode(RegistrationMode::Closed);
    });

    test('registration screen returns 404', function () {
        $response = $this->get(route('register'));

        $response->assertNotFound();
    });

    test('registration is rejected even with a valid invite', function () {
        ['invite' => $invite, 'token' => $token] = Invite::issue(User::factory()->admin()->create(), Role::User, 7);

        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'invite' => $token,
        ]);

        $response->assertSessionHasErrors(['email' => 'Registration is closed.']);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
        expect($invite->refresh()->used_at)->toBeNull();
    });
});

test('an invite sent as a list is treated as missing instead of crashing', function () {
    app(Settings::class)->setRegistrationMode(RegistrationMode::Invite);

    $this->get('/register?invite[]=abc')->assertForbidden();

    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'invite' => ['abc'],
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});
