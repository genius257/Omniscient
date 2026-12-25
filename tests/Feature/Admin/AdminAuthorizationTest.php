<?php

use App\Enums\Role;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('admin routes', [
    'admin' => ['GET', fn () => route('admin.index')],
    'users index' => ['GET', fn () => route('admin.users.index')],
    'users store' => ['POST', fn () => route('admin.users.store')],
    'users role' => ['PATCH', fn () => route('admin.users.role.update', User::factory()->create())],
    'users password' => ['PUT', fn () => route('admin.users.password.update', User::factory()->create())],
    'users destroy' => ['DELETE', fn () => route('admin.users.destroy', User::factory()->create())],
    'invites store' => ['POST', fn () => route('admin.invites.store')],
    'invites destroy' => ['DELETE', fn () => route('admin.invites.destroy', Invite::issue(User::factory()->admin()->create(), Role::User, 7)['invite'])],
    'settings edit' => ['GET', fn () => route('admin.settings.edit')],
    'settings update' => ['PUT', fn () => route('admin.settings.update')],
]);

test('guests are redirected to the login page', function (string $method, string $uri) {
    $response = $this->call($method, $uri);

    $response->assertRedirect(route('login'));
})->with('admin routes');

test('users who are not admins get 403', function (string $method, string $uri) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->call($method, $uri);

    $response->assertForbidden();
})->with('admin routes');

test('admin area opens on the servers page', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get(route('admin.index'));

    $response->assertRedirect(route('admin.servers.index'));
});
