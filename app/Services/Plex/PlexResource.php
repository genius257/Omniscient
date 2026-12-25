<?php

namespace App\Services\Plex;

/**
 * A server from the account's plex.tv resources. `accessToken` is the token for this one server
 * (for servers the account owns, plex.tv returns the account token itself).
 */
final readonly class PlexResource
{
    /**
     * @param  list<PlexConnection>  $connections
     */
    public function __construct(
        public string $identifier,
        public string $name,
        public bool $owned,
        public ?string $version,
        public ?string $platform,
        public bool $online,
        public string $accessToken,
        public array $connections,
    ) {}

    /**
     * @param  array<array-key, mixed>  $resource
     */
    public static function fromArray(array $resource): self
    {
        return new self(
            identifier: PlexValues::string($resource['clientIdentifier'] ?? null) ?? '',
            name: PlexValues::string($resource['name'] ?? null) ?? 'Plex Media Server',
            owned: PlexValues::bool($resource['owned'] ?? false),
            version: PlexValues::string($resource['productVersion'] ?? null),
            platform: PlexValues::string($resource['platform'] ?? null),
            online: PlexValues::bool($resource['presence'] ?? false),
            accessToken: PlexValues::string($resource['accessToken'] ?? null) ?? '',
            connections: array_map(PlexConnection::fromArray(...), PlexValues::list($resource, 'connections')),
        );
    }

    /**
     * The shape used to keep the resource in the (encrypted) link session.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'clientIdentifier' => $this->identifier,
            'name' => $this->name,
            'owned' => $this->owned,
            'productVersion' => $this->version,
            'platform' => $this->platform,
            'presence' => $this->online,
            'accessToken' => $this->accessToken,
            'connections' => array_map(fn (PlexConnection $connection): array => $connection->toArray(), $this->connections),
        ];
    }

    /**
     * Addresses worth testing, in order of preference: local http, local https, remote https, remote http.
     * Each connection gives its own URI (usually https on a plex.direct name) and plain http://address:port;
     * relay connections are left out.
     *
     * @return list<array{uri: string, kind: 'local'|'remote', protocol: 'http'|'https'}>
     */
    public function candidates(): array
    {
        $candidates = [];

        foreach ($this->connections as $position => $connection) {
            if ($connection->relay) {
                continue;
            }

            foreach ([$connection->uri, $connection->httpUri()] as $uri) {
                if ($uri === null || $uri === '' || isset($candidates[$uri])) {
                    continue;
                }

                $protocol = str_starts_with($uri, 'https://') ? 'https' : 'http';
                $kind = $connection->local ? 'local' : 'remote';

                $candidates[$uri] = [
                    'uri' => $uri,
                    'kind' => $kind,
                    'protocol' => $protocol,
                    'rank' => [self::rank($kind, $protocol), $connection->ipv6 ? 1 : 0, $position],
                ];
            }
        }

        usort($candidates, fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);

        return array_map(fn (array $candidate): array => [
            'uri' => $candidate['uri'],
            'kind' => $candidate['kind'],
            'protocol' => $candidate['protocol'],
        ], $candidates);
    }

    private static function rank(string $kind, string $protocol): int
    {
        return match ("{$kind} {$protocol}") {
            'local http' => 0,
            'local https' => 1,
            'remote https' => 2,
            default => 3,
        };
    }
}
