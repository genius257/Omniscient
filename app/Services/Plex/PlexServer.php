<?php

namespace App\Services\Plex;

use App\Contracts\MediaServerException;
use App\Contracts\ServerIdentity;
use App\Contracts\ServerLibrary;
use App\Enums\LibraryType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * A client for one Plex Media Server, built from a base URL and a token. Read-only: it never sends
 * refresh, analysis or file-check flags.
 */
class PlexServer
{
    public readonly string $baseUrl;

    public function __construct(
        private readonly PlexHttp $http,
        string $baseUrl,
        private readonly string $token,
    ) {
        $this->baseUrl = self::normalizeBaseUrl($baseUrl);
    }

    /**
     * scheme://host[:port][/path] without a trailing slash. User info, query strings and fragments are
     * dropped, so request URLs are always built from the address alone.
     */
    public static function normalizeBaseUrl(string $url): string
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return rtrim(trim($url), '/');
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim($parts['path'] ?? '', '/');

        return strtolower($parts['scheme']).'://'.$parts['host'].$port.$path;
    }

    public static function at(string $baseUrl, string $token): self
    {
        return new self(app(PlexHttp::class), $baseUrl, $token);
    }

    /**
     * Read who answers at the base URL (GET / with the token).
     *
     * @throws MediaServerException
     */
    public function identity(int $timeout = PlexHttp::TEST_TIMEOUT): ServerIdentity
    {
        $response = $this->get('/', timeout: $timeout);

        $identity = self::identityFrom($response);

        if ($identity === null) {
            throw new MediaServerException('This address did not answer like a Plex Media Server.');
        }

        return $identity;
    }

    /**
     * @return list<ServerLibrary>
     *
     * @throws MediaServerException
     */
    public function libraries(): array
    {
        $response = $this->get('/library/sections');

        if (! is_array($response->json('MediaContainer'))) {
            throw new MediaServerException('This address did not answer like a Plex Media Server.');
        }

        return array_map(
            fn (array $section): ServerLibrary => new ServerLibrary(
                key: PlexValues::string($section['key'] ?? null) ?? '',
                title: PlexValues::string($section['title'] ?? null) ?? '',
                type: self::libraryType(PlexValues::string($section['type'] ?? null)),
                serverType: PlexValues::string($section['type'] ?? null) ?? 'unknown',
                uuid: PlexValues::string($section['uuid'] ?? null),
            ),
            array_values(array_filter(
                PlexValues::list(PlexValues::container($response->json()), 'Directory'),
                fn (array $section): bool => PlexValues::string($section['key'] ?? null) !== null,
            )),
        );
    }

    /**
     * One page of a section's items of one type (GET /library/sections/{key}/all?type=N) with their external
     * IDs, oldest added first (without a sort, pages have no stable order). Filters are media queries whose
     * keys carry the operator, for example ['updatedAt>>' => 1766660000] for "updated at or after" (sent as
     * updatedAt%3E%3E=1766660000).
     *
     * @param  array<string, scalar>  $filters
     * @return array<array-key, mixed> the MediaContainer
     *
     * @throws MediaServerException also when the section no longer exists
     */
    public function sectionItems(string $sectionKey, int $type, int $start, int $size, array $filters = []): array
    {
        $response = $this->get('/library/sections/'.rawurlencode($sectionKey).'/all', [
            'type' => $type,
            'includeGuids' => 1,
            'sort' => 'addedAt:asc',
            ...$filters,
            'X-Plex-Container-Start' => $start,
            'X-Plex-Container-Size' => $size,
        ], timeout: PlexHttp::SYNC_TIMEOUT);

        $body = $response->json();

        if ($response->status() === 404) {
            throw new MediaServerException('The library no longer exists on the server.');
        }

        if (! is_array($body) || ! is_array($body['MediaContainer'] ?? null)) {
            throw new MediaServerException('This address did not answer like a Plex Media Server.');
        }

        return PlexValues::container($body);
    }

    /**
     * Full metadata of items (GET /library/metadata/{rk1,rk2,...}?includeGuids=1), $perRequest items per
     * request, all requests at once. Items the server no longer has are missing from the result. A request
     * answered with none of its items (a busy server may do that) is asked again item by item, and only an
     * item answered with 404 is taken for gone.
     *
     * @param  list<string>  $ratingKeys
     * @param  int<1, max>  $perRequest
     * @return list<array<array-key, mixed>> the MediaContainer of each request that found items
     *
     * @throws MediaServerException when any request fails, or a single item is answered without it (so no
     *                              item is taken for gone because of it)
     */
    public function metadata(array $ratingKeys, int $perRequest = 50): array
    {
        $chunks = array_chunk($ratingKeys, $perRequest);
        $concurrency = max(1, count($chunks));

        [$containers, $unanswered] = $this->metadataRound($chunks, $concurrency);

        if ($unanswered !== []) {
            [$found] = $this->metadataRound(array_map(fn (string $ratingKey): array => [$ratingKey], $unanswered), $concurrency);
            array_push($containers, ...$found);
        }

        return $containers;
    }

    /**
     * One request per chunk of rating keys, all at once.
     *
     * @param  list<list<string>>  $chunks
     * @param  int<1, max>  $concurrency
     * @return array{0: list<array<array-key, mixed>>, 1: list<string>} the containers with items, and the keys of
     *                                                                  multi-item requests answered with none
     *
     * @throws MediaServerException
     */
    private function metadataRound(array $chunks, int $concurrency): array
    {
        $requests = [];
        $keysOf = [];

        foreach ($chunks as $index => $chunk) {
            $requests["batch-{$index}"] = [
                'path' => '/library/metadata/'.implode(',', array_map(rawurlencode(...), $chunk)),
                'query' => ['includeGuids' => 1],
            ];
            $keysOf["batch-{$index}"] = $chunk;
        }

        $containers = [];
        $unanswered = [];

        foreach ($this->getMany($requests, $concurrency, PlexHttp::SYNC_TIMEOUT) as $name => $result) {
            if ($result instanceof Throwable) {
                throw new MediaServerException(PlexHttp::connectionError($result));
            }

            self::ensureUsable($result);

            if ($result->status() === 404) {
                continue;
            }

            $container = PlexValues::container($result->json());

            if (PlexValues::list($container, 'Metadata') !== []) {
                $containers[] = $container;
            } elseif (count($keysOf[$name]) > 1) {
                array_push($unanswered, ...$keysOf[$name]);
            } else {
                throw new MediaServerException('The server answered without the item it was asked for.');
            }
        }

        return [$containers, $unanswered];
    }

    /**
     * Server-wide search (GET /hubs/search). Returns the Metadata entries of every hub.
     *
     * @return list<array<array-key, mixed>>
     *
     * @throws MediaServerException
     */
    public function search(string $query, int $limitPerHub = 10): array
    {
        $response = $this->get('/hubs/search', ['query' => $query, 'limit' => $limitPerHub]);

        if ($response->status() === 404) {
            return [];
        }

        $items = [];

        foreach (PlexValues::list(PlexValues::container($response->json()), 'Hub') as $hub) {
            array_push($items, ...PlexValues::list($hub, 'Metadata'));
        }

        return $items;
    }

    /**
     * One GET request. Unsuccessful responses other than 404 throw.
     *
     * @param  array<string, scalar>  $query
     *
     * @throws MediaServerException
     */
    public function get(string $path, array $query = [], int $timeout = PlexHttp::TIMEOUT): Response
    {
        try {
            $response = $this->http->request($this->token, $timeout)->get($this->url($path), $query);
        } catch (ConnectionException $exception) {
            throw new MediaServerException(PlexHttp::connectionError($exception));
        }

        self::ensureUsable($response);

        return $response;
    }

    /**
     * Several GET requests at once. Each result is a Response or the Throwable that stopped it.
     *
     * @param  array<string, array{path: string, query: array<string, scalar>}>  $requests
     * @param  int<1, max>  $concurrency
     * @return array<string, Response|Throwable>
     */
    public function getMany(array $requests, int $concurrency = 8, int $timeout = PlexHttp::TIMEOUT): array
    {
        if ($requests === []) {
            return [];
        }

        /** @var array<string, Response|Throwable> */
        return Http::pool(fn (Pool $pool): array => array_map(
            fn (string $key): mixed => $this->http
                ->configure($pool->as($key), $this->token, $timeout)
                ->get($this->url($requests[$key]['path']), $requests[$key]['query']),
            array_keys($requests),
        ), $concurrency);
    }

    /**
     * Read the identity from a GET / response, or null when it is not a Plex Media Server answer.
     */
    public static function identityFrom(Response $response): ?ServerIdentity
    {
        $container = PlexValues::container($response->json());
        $identifier = PlexValues::string($container['machineIdentifier'] ?? null);

        if (! $response->successful() || $identifier === null || $identifier === '') {
            return null;
        }

        return new ServerIdentity(
            identifier: $identifier,
            name: PlexValues::string($container['friendlyName'] ?? null) ?? 'Plex Media Server',
            version: PlexValues::string($container['version'] ?? null),
            platform: PlexValues::string($container['platform'] ?? null),
        );
    }

    /**
     * @throws MediaServerException
     */
    public static function ensureUsable(Response $response): void
    {
        if ($response->successful() || $response->status() === 404) {
            return;
        }

        if ($response->status() === 401) {
            throw MediaServerException::unauthorized(PlexHttp::responseError($response));
        }

        throw new MediaServerException(PlexHttp::responseError($response));
    }

    /**
     * Plex section types Omniscient indexes; anything else (photo, ...) is unsupported.
     */
    public static function libraryType(?string $plexType): ?LibraryType
    {
        return match ($plexType) {
            'movie' => LibraryType::Movie,
            'show' => LibraryType::Show,
            'artist' => LibraryType::Music,
            default => null,
        };
    }

    private function url(string $path): string
    {
        return $this->baseUrl.'/'.ltrim($path, '/');
    }
}
