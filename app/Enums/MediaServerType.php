<?php

namespace App\Enums;

use App\Contracts\MediaServerClient;
use App\Services\Plex\PlexAdapter;

/**
 * Kinds of media server Omniscient can link. Each type has its own adapter.
 */
enum MediaServerType: string
{
    case Plex = 'plex';

    /**
     * The adapter that reads servers of this type.
     */
    public function client(): MediaServerClient
    {
        return match ($this) {
            self::Plex => app(PlexAdapter::class),
        };
    }
}
