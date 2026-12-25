<?php

namespace App\Services\Plex;

use App\Contracts\ServerStatus;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tests Plex addresses from the Omniscient server, all at once (GET / with the token, 4 s each).
 * An address only counts as reachable when the expected server answers there.
 */
class PlexConnectionTester
{
    public function __construct(private readonly PlexHttp $http) {}

    /**
     * @param  array<array-key, array{uri: string, token: string, identifier: string|null}>  $targets
     * @return array<array-key, ServerStatus> keyed like $targets
     */
    public function test(array $targets): array
    {
        if ($targets === []) {
            return [];
        }

        $keys = array_keys($targets);

        /** @var array<array-key, Response|Throwable> $results */
        $results = Http::pool(fn (Pool $pool): array => array_map(
            fn (int|string $key): mixed => $this->http
                ->configure($pool->as((string) $key), $targets[$key]['token'], PlexHttp::TEST_TIMEOUT)
                ->get(PlexServer::normalizeBaseUrl($targets[$key]['uri']).'/'),
            $keys,
        ));

        $statuses = [];

        foreach ($keys as $key) {
            $statuses[$key] = $this->status($results[(string) $key] ?? null, $targets[$key]['identifier']);
        }

        return $statuses;
    }

    private function status(Response|Throwable|null $result, ?string $expectedIdentifier): ServerStatus
    {
        if (! $result instanceof Response) {
            return ServerStatus::offline($result === null ? 'Could not connect.' : PlexHttp::connectionError($result));
        }

        if (! $result->successful()) {
            return ServerStatus::offline(PlexHttp::responseError($result));
        }

        $identity = PlexServer::identityFrom($result);

        if ($identity === null) {
            return ServerStatus::offline('This address did not answer like a Plex Media Server.');
        }

        if ($expectedIdentifier !== null && $identity->identifier !== $expectedIdentifier) {
            return ServerStatus::offline('A different Plex server answered at this address.');
        }

        return ServerStatus::online($identity, PlexHttp::latency($result));
    }
}
