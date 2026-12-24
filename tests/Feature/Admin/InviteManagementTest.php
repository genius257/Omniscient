<?php

use App\Enums\Role;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

describe('store', function () {
    test('creates an invite and flashes its link once', function () {
        $this->travelTo('2026-12-24 12:00:00');
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.invites.store'), ['role' => 'admin', 'valid_for_days' => 3]);

        $response->assertRedirectToRoute('admin.users.index');
        $inviteUrl = session('inviteUrl');
        expect($inviteUrl)->toStartWith(route('register').'?invite=');
        $invite = Invite::query()->sole();
        expect($invite->role)->toBe(Role::Admin);
        expect($invite->created_by)->toBe($admin->id);
        expect($invite->expires_at->toDateTimeString())->toBe('2026-12-27 12:00:00');
        expect($invite->token_hash)->not->toContain(str($inviteUrl)->after('invite=')->toString());
        $this->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page->component('admin/users')->where('inviteUrl', $inviteUrl));
        $this->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page->component('admin/users')->where('inviteUrl', null));
    });

    test('the flashed link registers an account with the invite role', function () {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.invites.store'), ['role' => 'admin', 'valid_for_days' => 7]);
        $inviteUrl = session('inviteUrl');
        auth()->logout();

        $this->get($inviteUrl)->assertOk();
        $this->post(route('register.store'), [
            'name' => 'Invited',
            'email' => 'invited@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'invite' => str($inviteUrl)->after('invite=')->toString(),
        ]);

        $this->assertDatabaseHas('users', ['email' => 'invited@example.com', 'role' => Role::Admin->value]);
    });

    test('rejects invalid invite options', function (array $options, string $field) {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.invites.store'), $options);

        $response->assertSessionHasErrors($field)->assertSessionMissing('inviteUrl');
        $this->assertDatabaseCount('invites', 0);
    })->with([
        'unknown role' => [['role' => 'owner', 'valid_for_days' => 7], 'role'],
        'zero days' => [['role' => 'user', 'valid_for_days' => 0], 'valid_for_days'],
        'more than 30 days' => [['role' => 'user', 'valid_for_days' => 31], 'valid_for_days'],
    ]);
});

describe('destroy', function () {
    test('revokes an invite so its link no longer works', function () {
        $admin = User::factory()->admin()->create();
        ['invite' => $invite, 'token' => $token] = Invite::issue($admin, Role::User, 7);

        $response = $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->delete(route('admin.invites.destroy', $invite));

        $response->assertRedirectToRoute('admin.users.index')->assertSessionHas('status', 'invite-revoked');
        $this->assertModelMissing($invite);
        auth()->logout();
        $this->get(route('register', ['invite' => $token]))->assertForbidden();
    });
});
