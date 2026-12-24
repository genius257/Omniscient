<?php

use App\Services\Database\DatabaseConfigurator;
use App\Services\Database\DatabaseConnectionFailed;
use App\Support\EnvironmentFile;
use Illuminate\Support\Facades\Artisan;

/*
 * A real MariaDB or PostgreSQL server is out of scope here. An SQLite file stands in for a
 * reachable server, and 127.0.0.1 port 1 for a server that refuses connections.
 */

beforeEach(function () {
    $this->database = (string) tempnam(sys_get_temp_dir(), 'omniscient-db-');
    $this->environmentFile = $this->useTemporaryEnvironmentFile("APP_NAME=Omniscient\nDB_CONNECTION=sqlite\n");
});

afterEach(function () {
    if (is_file($this->database)) {
        unlink($this->database);
    }
});

dataset('unreachable server', [
    'postgresql' => [[
        'driver' => 'pgsql',
        'host' => '127.0.0.1',
        'port' => 1,
        'database' => 'omniscient',
        'username' => 'omniscient',
        'password' => 'secret',
    ]],
]);

test('connection test fails when the server cannot be reached', function (array $connection) {
    expect(fn () => app(DatabaseConfigurator::class)->test($connection))
        ->toThrow(DatabaseConnectionFailed::class);
})->with('unreachable server');

test('applying a connection migrates the new database and saves the connection', function () {
    app(DatabaseConfigurator::class)->apply([
        'driver' => 'sqlite',
        'host' => 'db.example.test',
        'port' => 5432,
        'database' => $this->database,
        'username' => 'omniscient',
        'password' => "it's secret",
    ]);

    $tables = (new PDO("sqlite:{$this->database}"))->query("select name from sqlite_master where type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    expect($tables)->toContain('users', 'settings', 'invites');
    $environment = new EnvironmentFile($this->environmentFile);
    expect($environment->get('APP_NAME'))->toBe('Omniscient');
    expect($environment->get('DB_CONNECTION'))->toBe('sqlite');
    expect($environment->get('DB_HOST'))->toBe('db.example.test');
    expect($environment->get('DB_PORT'))->toBe('5432');
    expect($environment->get('DB_DATABASE'))->toBe($this->database);
    expect($environment->get('DB_USERNAME'))->toBe('omniscient');
    expect($environment->get('DB_PASSWORD'))->toBe("it's secret");
});

test('applying a connection changes nothing when the server cannot be reached', function (array $connection) {
    Artisan::shouldReceive('call')->never();

    expect(fn () => app(DatabaseConfigurator::class)->apply($connection))
        ->toThrow(DatabaseConnectionFailed::class);
    expect(file_get_contents($this->environmentFile))->toBe("APP_NAME=Omniscient\nDB_CONNECTION=sqlite\n");
})->with('unreachable server');

test('applying a connection keeps the environment file when the migration fails', function () {
    Artisan::shouldReceive('call')->once()->andThrow(new RuntimeException('Migration table could not be created.'));

    expect(fn () => app(DatabaseConfigurator::class)->apply([
        'driver' => 'sqlite',
        'host' => 'db.example.test',
        'port' => 5432,
        'database' => $this->database,
        'username' => 'omniscient',
        'password' => 'secret',
    ]))->toThrow(DatabaseConnectionFailed::class, 'Migration table could not be created.');
    expect(file_get_contents($this->environmentFile))->toBe("APP_NAME=Omniscient\nDB_CONNECTION=sqlite\n");
});

test('applying a connection reports an environment file that cannot be written', function () {
    Artisan::shouldReceive('call')->once()->andReturn(0);
    $this->app->instance(EnvironmentFile::class, new EnvironmentFile(sys_get_temp_dir().'/omniscient-missing-'.uniqid().'/.env'));

    expect(fn () => app(DatabaseConfigurator::class)->apply([
        'driver' => 'sqlite',
        'host' => 'db.example.test',
        'port' => 5432,
        'database' => $this->database,
        'username' => 'omniscient',
        'password' => 'secret',
    ]))->toThrow(DatabaseConnectionFailed::class);
});
