<?php

namespace App\Services\Plex;

use Carbon\CarbonImmutable;

/**
 * A plex.tv sign-in PIN. Only the id and expiry are kept between requests; the full plex.tv response
 * (which includes the caller's location) is never stored or logged.
 */
final readonly class PlexPin
{
    public function __construct(
        public int $id,
        public string $code,
        public CarbonImmutable $expiresAt,
    ) {}
}
