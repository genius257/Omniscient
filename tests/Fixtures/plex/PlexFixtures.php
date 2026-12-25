<?php

namespace Tests\Fixtures\plex;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

/**
 * Synthetic Plex responses built from the documented shapes (.notes/research/plex-api.md).
 * Every title, token, address and identifier here is made up.
 */
final class PlexFixtures
{
    public const string ACCOUNT_TOKEN = 'synthetic-account-token';

    public const string SHARED_TOKEN = 'synthetic-shared-token';

    public const string MACHINE_IDENTIFIER = '0a1b2c3d4e5f60718293a4b5c6d7e8f901234567';

    public const string SHARED_IDENTIFIER = 'fedcba9876543210fedcba9876543210fedcba98';

    public const string PLEX_DIRECT_HASH = '00112233445566778899aabbccddeeff';

    public const string LOCAL_HTTP = 'http://192.168.1.10:32400';

    public const string LOCAL_HTTPS = 'https://192-168-1-10.'.self::PLEX_DIRECT_HASH.'.plex.direct:32400';

    public const string REMOTE_HTTPS = 'https://203-0-113-7.'.self::PLEX_DIRECT_HASH.'.plex.direct:32400';

    public const string REMOTE_HTTP = 'http://203.0.113.7:32400';

    /**
     * @return array<array-key, mixed>
     */
    public static function json(string $name): array
    {
        return json_decode((string) file_get_contents(__DIR__."/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $overrides  merged into MediaContainer (or the top level when there is none)
     */
    public static function response(string $name, array $overrides = [], int $status = 200): PromiseInterface
    {
        $body = self::json($name);

        if (isset($body['MediaContainer'])) {
            $body['MediaContainer'] = [...$body['MediaContainer'], ...$overrides];
        } else {
            $body = [...$body, ...$overrides];
        }

        return Http::response($body, $status);
    }

    /**
     * GET / of a server with the given machine identifier.
     */
    public static function identity(string $machineIdentifier = self::MACHINE_IDENTIFIER, string $name = 'Attic Server'): PromiseInterface
    {
        return self::response('identity', ['machineIdentifier' => $machineIdentifier, 'friendlyName' => $name]);
    }
}
