<?php

namespace App\Services\Plex;

/**
 * Reads Plex's loosely typed JSON: booleans may arrive as true/false, 0/1 or "0"/"1", and numbers as strings.
 */
final class PlexValues
{
    public static function string(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }

    public static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    public static function bool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function array(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The list of arrays under $key (for example Metadata or Directory), skipping anything malformed.
     *
     * @param  array<array-key, mixed>  $container
     * @return list<array<array-key, mixed>>
     */
    public static function list(array $container, string $key): array
    {
        return array_values(array_filter(self::array($container[$key] ?? null), is_array(...)));
    }

    /**
     * The MediaContainer of a PMS response body.
     *
     * @return array<array-key, mixed>
     */
    public static function container(mixed $body): array
    {
        return is_array($body) ? self::array($body['MediaContainer'] ?? null) : [];
    }
}
