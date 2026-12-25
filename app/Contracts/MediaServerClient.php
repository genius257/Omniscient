<?php

namespace App\Contracts;

use App\Enums\MediaItemType;
use App\Models\MediaServer;
use Carbon\CarbonInterface;

/**
 * What Omniscient reads from a linked media server, one implementation per MediaServerType
 * (resolved with MediaServerType::client()). Implementations only read; they never change the server.
 */
interface MediaServerClient
{
    /**
     * Check the given servers concurrently.
     *
     * @param  iterable<MediaServer>  $servers
     * @return array<int, ServerStatus> keyed by server id
     */
    public function statuses(iterable $servers): array;

    /**
     * Read the server's libraries, including kinds Omniscient does not support (their type is null).
     *
     * @return list<ServerLibrary>
     *
     * @throws MediaServerException when the server cannot be reached or rejects the token
     */
    public function libraries(MediaServer $server): array;

    /**
     * One page of a library's items of one type, with their external IDs, in a stable order (oldest added
     * first). With $changedSince, only items the server changed at or after that moment.
     *
     * @throws MediaServerException when the server cannot be reached, rejects the token or no longer has the library
     */
    public function items(MediaServer $server, string $libraryKey, MediaItemType $type, int $offset, int $limit, ?CarbonInterface $changedSince = null): ServerItemPage;

    /**
     * Full details of the given items: fields, external IDs, every tag, and versions with their parts and
     * streams. Requests of at most $perRequest items run concurrently. Items the server no longer has are left
     * out; when any request fails, the whole call throws, so no item is taken for gone by mistake. A request
     * answered without any of its items is checked again item by item.
     *
     * @param  list<string>  $itemKeys
     * @param  int<1, max>  $perRequest
     * @return list<ServerItem>
     *
     * @throws MediaServerException when the server cannot be reached, rejects the token or answers a single item without it
     */
    public function itemDetails(MediaServer $server, array $itemKeys, int $perRequest = 50): array;
}
