<?php

use App\Enums\Role;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

describe('index', function () {
    test('lists accounts and pending invites', function () {
        $admin = User::factory()->admin()->create(['name' => 'Alice Admin']);
        $user = User::factory()->create(['name' => 'Bob User']);
        ['invite' => $pending] = Invite::issue($admin, Role::User, 7);
        Invite::issue($admin, Role::User, 7)['invite']->markUsedBy($user);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/users')
            ->has('users', 2)
            ->where('users.0.email', $admin->email)
            ->where('users.0.role', 'admin')
            ->where('users.0.isCurrentUser', true)
            ->where('users.1.email', $user->email)
            ->where('users.1.role', 'user')
            ->where('users.1.isCurrentUser', false)
            ->has('invites', 1)
            ->where('invites.0.id', $pending->id)
            ->where('registrationMode', 'invite')
            ->where('inviteUrl', null),
        );
    });

    test('does not list expired invites', function () {
        $admin = User::factory()->admin()->create();
        Invite::issue($admin, Role::User, 1);
        $this->travel(2)->days();

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertInertia(fn (Assert $page) => $page->component('admin/users')->has('invites', 0));
    });
});

describe('store', function () {
    test('creates an account with the chosen role', function () {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), [
                'name' => 'New Admin',
                'email' => 'New.Admin@Example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'admin',
            ]);

        $response->assertRedirectToRoute('admin.users.index')->assertSessionHas('status', 'user-created');
        $user = User::query()->where('email', 'new.admin@example.com')->firstOrFail();
        expect($user->role)->toBe(Role::Admin);
        expect(Hash::check('password', $user->password))->toBeTrue();
    });

    test('rejects an email address that is already used', function () {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Someone',
            'email' => 'Taken@Example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'user',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 2);
    });

    test('rejects an unknown role', function () {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Someone',
            'email' => 'someone@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'owner',
        ]);

        $response->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'someone@example.com']);
    });
});

describe('role', function () {
    test('changes the role of another account', function () {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->patch(route('admin.users.role.update', $user), ['role' => 'admin']);

        $response->assertRedirectToRoute('admin.users.index')->assertSessionHas('status', 'role-updated');
        expect($user->refresh()->role)->toBe(Role::Admin);
    });

    test('does not let admins change their own role', function () {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->patch(route('admin.users.role.update', $admin), ['role' => 'user']);

        $response->assertSessionHasErrors(['role' => 'You cannot change your own role.']);
        expect($admin->refresh()->role)->toBe(Role::Admin);
    });

    test('rejects an unknown role', function () {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->patch(route('admin.users.role.update', $user), ['role' => 'owner']);

        $response->assertSessionHasErrors('role');
        expect($user->refresh()->role)->toBe(Role::User);
    });
});

describe('password', function () {
    test('sets a new password for an account', function () {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.password.update', $user), [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response->assertRedirectToRoute('admin.users.index')->assertSessionHas('status', 'password-reset');
        expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
    });

    test('requires the new password to be confirmed', function () {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($admin)->put(route('admin.users.password.update', $user), [
            'password' => 'new-password',
            'password_confirmation' => 'other-password',
        ]);

        $response->assertSessionHasErrors('password');
        expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
    });
});

describe('destroy', function () {
    test('removes another account', function () {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->delete(route('admin.users.destroy', $user));

        $response->assertRedirectToRoute('admin.users.index')->assertSessionHas('status', 'user-removed');
        $this->assertModelMissing($user);
    });

    test('does not let admins remove their own account', function () {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $admin));

        $response->assertSessionHasErrors(['user' => 'You cannot remove your own account here.']);
        $this->assertModelExists($admin);
    });
});
