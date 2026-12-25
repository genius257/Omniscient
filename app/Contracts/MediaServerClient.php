<?php

namespace App\Contracts;

use App\Models\MediaServer;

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
}
