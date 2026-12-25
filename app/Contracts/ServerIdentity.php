<?php

namespace App\Contracts;

/**
 * Who answered at an address: the server's own ID (Plex: machineIdentifier), name and software.
 */
final readonly class ServerIdentity
{
    public function __construct(
        public string $identifier,
        public string $name,
        public ?string $version,
        public ?string $platform,
    ) {}
}
