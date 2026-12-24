<?php

namespace App\Services\Database;

use App\Support\EnvironmentFile;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Shows and changes the database connection during first-run setup.
 *
 * SQLite is the default. Setup can switch to MariaDB, MySQL or PostgreSQL; the new database is
 * tested and migrated before the .env file is changed, so a failed switch leaves everything as it was.
 */
class DatabaseConfigurator
{
    /**
     * Drivers setup can switch to.
     */
    public const array DRIVERS = ['mariadb', 'mysql', 'pgsql'];

    private const string PROBE = 'setup_probe';

    public function __construct(private readonly EnvironmentFile $environmentFile) {}

    /**
     * @return array{driver: string, host: string|null, port: string|null, database: string|null, username: string|null, managedByEnvironment: bool}
     */
    public function current(): array
    {
        $driver = config()->string('database.default');
        $prefix = "database.connections.{$driver}";

        return [
            'driver' => $driver,
            'host' => $this->stringOrNull(config("{$prefix}.host")),
            'port' => $this->stringOrNull(config("{$prefix}.port")),
            'database' => $this->stringOrNull(config("{$prefix}.database")),
            'username' => $this->stringOrNull(config("{$prefix}.username")),
            'managedByEnvironment' => $this->managedByEnvironment(),
        ];
    }

    /**
     * Whether the container environment, not the .env file, decides the connection.
     * Then it can only be changed in the container settings.
     */
    public function managedByEnvironment(): bool
    {
        $effective = Env::get('DB_CONNECTION');

        return $effective !== null && $effective !== $this->environmentFile->get('DB_CONNECTION');
    }

    /**
     * @param  array{driver: string, host: string, port: int, database: string, username: string, password: string}  $connection
     *
     * @throws DatabaseConnectionFailed
     */
    public function test(array $connection): void
    {
        config(['database.connections.'.self::PROBE => [
            ...config()->array("database.connections.{$connection['driver']}"),
            'host' => $connection['host'],
            'port' => $connection['port'],
            'database' => $connection['database'],
            'username' => $connection['username'],
            'password' => $connection['password'],
        ]]);

        DB::purge(self::PROBE);

        try {
            DB::connection(self::PROBE)->getPdo();
        } catch (Throwable $exception) {
            DB::purge(self::PROBE);

            throw new DatabaseConnectionFailed($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * Test the connection, migrate the new database, then point the .env file at it.
     *
     * @param  array{driver: string, host: string, port: int, database: string, username: string, password: string}  $connection
     *
     * @throws DatabaseConnectionFailed
     */
    public function apply(array $connection): void
    {
        $this->test($connection);

        try {
            Artisan::call('migrate', ['--database' => self::PROBE, '--force' => true]);
        } catch (Throwable $exception) {
            throw new DatabaseConnectionFailed($exception->getMessage(), previous: $exception);
        } finally {
            DB::purge(self::PROBE);
        }

        try {
            $this->environmentFile->set([
                'DB_CONNECTION' => $connection['driver'],
                'DB_HOST' => $connection['host'],
                'DB_PORT' => (string) $connection['port'],
                'DB_DATABASE' => $connection['database'],
                'DB_USERNAME' => $connection['username'],
                'DB_PASSWORD' => $connection['password'],
            ]);
        } catch (Throwable $exception) {
            throw new DatabaseConnectionFailed($exception->getMessage(), previous: $exception);
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
