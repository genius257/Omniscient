<?php

namespace App\Contracts;

use App\Enums\MediaItemType;
use Carbon\CarbonImmutable;

/**
 * One library item as the server reports it. `key` is the server's own ID for it (Plex: ratingKey); parents
 * are referenced by their keys. Numbers that are counted from one (`index` = episode, season or track number,
 * `parentIndex` = season or disc number) keep the server's meaning. `libraryKey` is the library the server
 * says the item is in, when it says.
 */
final readonly class ServerItem
{
    /**
     * @param  array<string, string>  $externalIds  provider (imdb, tmdb, tvdb, mbid) => ID
     * @param  list<string>  $genres
     * @param  list<string>  $collections
     * @param  list<ServerItemVersion>|null  $versions  null when the response carried no media information
     * @param  list<ServerItemPerson>  $people  cast and crew in the server's order (lists may carry only some)
     */
    public function __construct(
        public string $key,
        public MediaItemType $type,
        public string $title,
        public ?string $parentKey = null,
        public ?string $grandparentKey = null,
        public ?string $guid = null,
        public ?string $titleSort = null,
        public ?string $originalTitle = null,
        public ?string $parentTitle = null,
        public ?string $grandparentTitle = null,
        public ?int $year = null,
        public ?int $index = null,
        public ?int $parentIndex = null,
        public ?string $summary = null,
        public ?string $contentRating = null,
        public ?string $studio = null,
        public ?string $originallyAvailableAt = null,
        public ?int $duration = null,
        public ?int $leafCount = null,
        public ?int $childCount = null,
        public ?float $audienceRating = null,
        public ?string $thumb = null,
        public ?string $art = null,
        public ?CarbonImmutable $addedAt = null,
        public ?CarbonImmutable $updatedAt = null,
        public array $externalIds = [],
        public array $genres = [],
        public array $collections = [],
        public ?array $versions = null,
        public ?string $libraryKey = null,
        public array $people = [],
    ) {}
}
