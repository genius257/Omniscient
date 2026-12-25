<?php

namespace App\Services\Plex;

/**
 * One address plex.tv lists for a server (a "connection" in the resources response).
 */
final readonly class PlexConnection
{
    public function __construct(
        public string $protocol,
        public string $address,
        public int $port,
        public string $uri,
        public bool $local,
        public bool $relay,
        public bool $ipv6,
    ) {}

    /**
     * @param  array<array-key, mixed>  $connection
     */
    public static function fromArray(array $connection): self
    {
        return new self(
            protocol: PlexValues::string($connection['protocol'] ?? null) ?? 'http',
            address: PlexValues::string($connection['address'] ?? null) ?? '',
            port: PlexValues::int($connection['port'] ?? null) ?? 32400,
            uri: rtrim(PlexValues::string($connection['uri'] ?? null) ?? '', '/'),
            local: PlexValues::bool($connection['local'] ?? false),
            relay: PlexValues::bool($connection['relay'] ?? false),
            ipv6: PlexValues::bool($connection['IPv6'] ?? $connection['ipv6'] ?? false),
        );
    }

    /**
     * @return array{protocol: string, address: string, port: int, uri: string, local: bool, relay: bool, IPv6: bool}
     */
    public function toArray(): array
    {
        return [
            'protocol' => $this->protocol,
            'address' => $this->address,
            'port' => $this->port,
            'uri' => $this->uri,
            'local' => $this->local,
            'relay' => $this->relay,
            'IPv6' => $this->ipv6,
        ];
    }

    /**
     * The plain http://address:port form of this connection.
     */
    public function httpUri(): ?string
    {
        if ($this->address === '') {
            return null;
        }

        $host = $this->ipv6 || str_contains($this->address, ':') ? "[{$this->address}]" : $this->address;

        return "http://{$host}:{$this->port}";
    }
}
