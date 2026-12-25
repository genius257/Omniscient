<?php

namespace App\Contracts;

/**
 * A video (1), audio (2) or subtitle (3) stream of a version. External streams are sidecar files, for
 * example an .srt next to the video.
 */
final readonly class ServerItemStream
{
    public const int VIDEO = 1;

    public const int AUDIO = 2;

    public const int SUBTITLE = 3;

    public function __construct(
        public int $type,
        public ?string $codec = null,
        public ?string $languageCode = null,
        public ?string $languageTag = null,
        public ?int $channels = null,
        public bool $isDefault = false,
        public bool $isExternal = false,
        public ?string $displayTitle = null,
    ) {}
}
