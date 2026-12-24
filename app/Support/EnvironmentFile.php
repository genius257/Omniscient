<?php

namespace App\Support;

use Dotenv\Dotenv;
use RuntimeException;

/**
 * Reads and updates keys in the application's .env file.
 *
 * The file is rewritten in place rather than replaced, because in the Docker image .env is a
 * symlink into /config and the application directory itself is not writable.
 */
class EnvironmentFile
{
    public function __construct(private readonly string $path) {}

    public function get(string $key): ?string
    {
        return Dotenv::parse($this->read())[$key] ?? null;
    }

    /**
     * Set the given keys, keeping every other line as it is.
     *
     * @param  array<string, string>  $values
     *
     * @throws RuntimeException when a value cannot be stored so that it reads back unchanged
     */
    public function set(array $values): void
    {
        $contents = $this->read();

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            if (preg_match($pattern, $contents) === 1) {
                $contents = (string) preg_replace($pattern, addcslashes($line, '\\$'), $contents, 1);
            } else {
                $contents = ($contents === '' ? '' : rtrim($contents, "\n")."\n").$line."\n";
            }
        }

        $parsed = Dotenv::parse($contents);

        foreach ($values as $key => $value) {
            if (($parsed[$key] ?? null) !== $value) {
                throw new RuntimeException("The value for {$key} cannot be stored in the environment file.");
            }
        }

        if (file_put_contents($this->path, $contents, LOCK_EX) === false) {
            throw new RuntimeException('The environment file could not be written.');
        }
    }

    private function read(): string
    {
        if (! is_file($this->path)) {
            return '';
        }

        return (string) file_get_contents($this->path);
    }

    private function quote(string $value): string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_.\/:@-]+$/', $value) === 1) {
            return $value;
        }

        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.addcslashes($value, '\\"').'"';
    }
}
