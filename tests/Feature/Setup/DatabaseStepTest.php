<?php

use App\Models\User;
use App\Services\Database\DatabaseConfigurator;
use App\Services\Database\DatabaseConnectionFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->markSetupIncomplete();
});

dataset('connection details', [
    'postgresql' => [[
        'driver' => 'pgsql',
        'host' => '  db.example.test  ',
        'port' => '5432',
        'database' => ' omniscient ',
        'username' => ' omniscient ',
        'password' => ' secret with spaces ',
    ]],
]);

test('database step shows the current connection', function () {
    $connection = config('database.default');
    config([
        "database.connections.{$connection}.host" => 'db.example.test',
        "database.connections.{$connection}.port" => 3306,
        "database.connections.{$connection}.database" => 'omniscient',
        "database.connections.{$connection}.username" => 'omniscient',
    ]);
    $this->useTemporaryEnvironmentFile('DB_CONNECTION='.Env::get('DB_CONNECTION')."\n");

    $response = $this->get(route('setup.database'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('setup/database')
        ->where('current', [
            'driver' => $connection,
            'host' => 'db.example.test',
            'port' => '3306',
            'database' => 'omniscient',
            'username' => 'omniscient',
            'managedByEnvironment' => false,
        ])
        ->where('drivers', ['mariadb', 'mysql', 'pgsql']),
    );
});

test('database step marks a connection set by the container environment as read-only', function () {
    $this->useTemporaryEnvironmentFile("APP_NAME=Omniscient\n");

    $response = $this->get(route('setup.database'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('setup/database')
        ->where('current.managedByEnvironment', true),
    );
});

test('connection test reports a working connection', function (array $details) {
    $this->mock(DatabaseConfigurator::class, function (MockInterface $mock) {
        $mock->shouldReceive('test')->once()->with([
            'driver' => 'pgsql',
            'host' => 'db.example.test',
            'port' => 5432,
            'database' => 'omniscient',
            'username' => 'omniscient',
            'password' => ' secret with spaces ',
        ]);
    });

    $response = $this->from(route('setup.database'))->post(route('setup.database.test'), $details);

    $response->assertRedirectToRoute('setup.database')->assertSessionHas('status', 'connection-ok');
})->with('connection details');

test('connection test reports why the connection failed', function (array $details) {
    $this->mock(DatabaseConfigurator::class, function (MockInterface $mock) {
        $mock->shouldReceive('test')->once()->andThrow(new DatabaseConnectionFailed('Connection refused'));
    });

    $response = $this->from(route('setup.database'))->post(route('setup.database.test'), $details);

    $response->assertRedirectToRoute('setup.database')
        ->assertSessionHasErrors(['connection' => 'Could not use this database: Connection refused'])
        ->assertSessionMissing('status');
})->with('connection details');

test('connection test requires the connection details', function () {
    $response = $this->post(route('setup.database.test'), []);

    $response->assertSessionHasErrors(['driver', 'host', 'port', 'database', 'username']);
});

test('connection test rejects drivers setup cannot switch to', function () {
    $response = $this->post(route('setup.database.test'), [
        'driver' => 'sqlite',
        'host' => 'db.example.test',
        'port' => 70000,
        'database' => 'omniscient',
        'username' => 'omniscient',
    ]);

    $response->assertSessionHasErrors(['driver', 'port']);
});

test('saving the connection applies it and continues to the admin step', function (array $details) {
    $this->mock(DatabaseConfigurator::class, function (MockInterface $mock) {
        $mock->shouldReceive('managedByEnvironment')->andReturnFalse();
        $mock->shouldReceive('apply')->once()->with([
            'driver' => 'pgsql',
            'host' => 'db.example.test',
            'port' => 5432,
            'database' => 'omniscient',
            'username' => 'omniscient',
            'password' => ' secret with spaces ',
        ]);
    });

    $response = $this->put(route('setup.database.update'), $details);

    $response->assertRedirectToRoute('setup.admin');
})->with('connection details');

test('saving the connection reports why it failed', function (array $details) {
    $this->mock(DatabaseConfigurator::class, function (MockInterface $mock) {
        $mock->shouldReceive('managedByEnvironment')->andReturnFalse();
        $mock->shouldReceive('apply')->once()->andThrow(new DatabaseConnectionFailed('Access denied for user'));
    });

    $response = $this->from(route('setup.database'))->put(route('setup.database.update'), $details);

    $response->assertRedirectToRoute('setup.database')
        ->assertSessionHasErrors(['connection' => 'Could not use this database: Access denied for user']);
})->with('connection details');

test('saving the connection returns 403 when the container environment sets it', function (array $details) {
    $path = $this->useTemporaryEnvironmentFile("APP_NAME=Omniscient\n");

    $response = $this->put(route('setup.database.update'), $details);

    $response->assertForbidden();
    expect(file_get_contents($path))->toBe("APP_NAME=Omniscient\n");
})->with('connection details');

describe('once an admin exists', function () {
    beforeEach(function () {
        User::factory()->admin()->create();
    });

    test('database step redirects to the preferences step', function () {
        $response = $this->get(route('setup.database'));

        $response->assertRedirectToRoute('setup.preferences');
    });

    test('connection test returns 403', function (array $details) {
        $this->mock(DatabaseConfigurator::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('test');
        });

        $response = $this->post(route('setup.database.test'), $details);

        $response->assertForbidden();
    })->with('connection details');

    test('saving the connection returns 403', function (array $details) {
        $this->mock(DatabaseConfigurator::class, function (MockInterface $mock) {
            $mock->shouldReceive('managedByEnvironment')->andReturnFalse();
            $mock->shouldNotReceive('apply');
        });

        $response = $this->put(route('setup.database.update'), $details);

        $response->assertForbidden();
    })->with('connection details');
});
