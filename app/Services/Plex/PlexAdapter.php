<?php

namespace App\Services\Plex;

use App\Contracts\MediaServerClient;
use App\Contracts\ServerItemPage;
use App\Enums\MediaItemType;
use App\Models\MediaServer;
use Carbon\CarbonInterface;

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
        return $this->server($server)->libraries();
    }

    /**
     * Changes are asked for with Plex's media query updatedAt>>=<epoch seconds>.
     */
    public function items(MediaServer $server, string $libraryKey, MediaItemType $type, int $offset, int $limit, ?CarbonInterface $changedSince = null): ServerItemPage
    {
        $filters = $changedSince === null ? [] : ['updatedAt>>' => $changedSince->getTimestamp()];

        return PlexItemMapper::page(
            $this->server($server)->sectionItems($libraryKey, $type->plexTypeNumber(), $offset, $limit, $filters),
            $type,
        );
    }

    public function itemDetails(MediaServer $server, array $itemKeys, int $perRequest = 50): array
    {
        return array_merge(...array_map(
            PlexItemMapper::items(...),
            $this->server($server)->metadata($itemKeys, $perRequest),
        ));
    }

    private function server(MediaServer $server): PlexServer
    {
        return PlexServer::at($server->base_url, $server->access_token);
    }
}
