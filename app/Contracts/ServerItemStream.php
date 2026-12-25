<?php

namespace App\Contracts;

/**
 * A video (1), audio (2) or subtitle (3) stream of a version. External streams are sidecar files, for
 * example an .srt next to the video. `title` is the stream's own title from the file (for example
 * "Commentary" or "SDH"); `language` is the language's display name; `bitrate` is in kb/s; `frameRate` is
 * the exact frames per second of a video stream.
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
        public ?string $title = null,
        public ?string $extendedDisplayTitle = null,
        public ?string $language = null,
        public ?string $profile = null,
        public ?int $bitrate = null,
        public bool $isForced = false,
        public bool $isHearingImpaired = false,
        public ?float $frameRate = null,
    ) {}
}
