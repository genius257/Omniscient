<?php

namespace App\Contracts;

/**
 * One version of an item (Plex: Media). `hdr` is dolby_vision, hdr10, hdr10_plus, hlg, or null for SDR or
 * unknown. Streams are only known from an item's full details.
 */
final readonly class ServerItemVersion
{
    /**
     * @param  list<ServerItemPart>  $parts
     * @param  list<ServerItemStream>  $streams
     */
    public function __construct(
        public ?int $id = null,
        public ?string $videoResolution = null,
        public ?int $width = null,
        public ?int $height = null,
        public ?string $videoCodec = null,
        public ?string $videoProfile = null,
        public ?string $videoFrameRate = null,
        public ?string $hdr = null,
        public ?string $audioCodec = null,
        public ?int $audioChannels = null,
        public ?string $audioProfile = null,
        public ?int $bitrate = null,
        public ?string $container = null,
        public ?int $duration = null,
        public array $parts = [],
        public array $streams = [],
    ) {}
}
