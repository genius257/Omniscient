<?php

use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

dataset('server admin routes', [
    'servers index' => ['GET', fn () => route('admin.servers.index')],
    'servers refresh' => ['POST', fn () => route('admin.servers.libraries.refresh', MediaServer::factory()->create())],
    'servers destroy' => ['DELETE', fn () => route('admin.servers.destroy', MediaServer::factory()->create())],
    'link show' => ['GET', fn () => route('admin.servers.link')],
    'link sign in' => ['GET', fn () => route('admin.servers.link.sign-in')],
    'link signed in' => ['GET', fn () => route('admin.servers.link.signed-in')],
    'link server' => ['POST', fn () => route('admin.servers.link.server')],
    'link address' => ['POST', fn () => route('admin.servers.link.address')],
    'link manual' => ['POST', fn () => route('admin.servers.link.manual')],
    'link store' => ['POST', fn () => route('admin.servers.link.store')],
    'link cancel' => ['DELETE', fn () => route('admin.servers.link.cancel')],
    'libraries update' => ['PATCH', fn () => route('admin.libraries.update', Library::factory()->create())],
    'diagnostics index' => ['GET', fn () => route('admin.diagnostics.index')],
    'diagnostics search' => ['GET', fn () => route('admin.diagnostics.search')],
    'diagnostics export' => ['POST', fn () => route('admin.diagnostics.export')],
]);

test('guests are redirected to the login page', function (string $method, string $uri) {
    $response = $this->call($method, $uri);

    $response->assertRedirect(route('login'));
})->with('server admin routes');

test('users who are not admins get 403', function (string $method, string $uri) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->call($method, $uri);

    $response->assertForbidden();
})->with('server admin routes');
