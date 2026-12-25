<?php

namespace App\Services\Plex;

use App\Contracts\MediaServerClient;
use App\Models\MediaServer;

/**
 * MediaServerClient for linked Plex servers.
 */
class PlexAdapter implements MediaServerClient
{
    public function __construct(private readonly PlexConnectionTester $tester) {}

    public function statuses(iterable $servers): array
    {
        $targets = [];

        foreach ($servers as $server) {
            $targets[$server->id] = [
                'uri' => $server->base_url,
                'token' => $server->access_token,
                'identifier' => $server->identifier,
            ];
        }

        return $this->tester->test($targets);
    }

    public function libraries(MediaServer $server): array
    {
        return PlexServer::at($server->base_url, $server->access_token)->libraries();
    }
}
