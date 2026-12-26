<?php

namespace App\Contracts;

use App\Enums\MediaItemType;
use Carbon\CarbonImmutable;

/**
 * One library item as the server reports it. `key` is the server's own ID for it (Plex: ratingKey); parents
 * are referenced by their keys. Numbers that are counted from one (`index` = episode, season or track number,
 * `parentIndex` = season or disc number) keep the server's meaning. `libraryKey` is the library the server
 * says the item is in, when it says. `ratingCount` is how many people rated the item (Plex: Last.fm listeners
 * of a track).
 */
final readonly class ServerItem
{
    /** Genres (any item). */
    public const string GENRE = 'genre';

    /** Collections the item is in (any item). */
    public const string COLLECTION = 'collection';

    /** Music styles of artists and albums ("Dream Pop"). */
    public const string STYLE = 'style';

    /** Moods of artists, albums and tracks ("Wistful"). */
    public const string MOOD = 'mood';

    /** An album's release type ("Album", "EP", "Single", "Compilation"). */
    public const string FORMAT = 'format';

    /** An album's release subtype ("Live", "Remix", "Demo"). */
    public const string SUBFORMAT = 'subformat';

    /** Countries of an artist (or a movie or show). */
    public const string COUNTRY = 'country';

    /**
     * @param  array<string, string>  $externalIds  provider (imdb, tmdb, tvdb, mbid) => ID
     * @param  array<string, list<string>>  $tags  kind (GENRE, STYLE, ...) => values in the server's order; kinds
     *                                             without values are left out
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
        public ?int $ratingCount = null,
        public ?string $thumb = null,
        public ?string $art = null,
        public ?CarbonImmutable $addedAt = null,
        public ?CarbonImmutable $updatedAt = null,
        public array $externalIds = [],
        public array $tags = [],
        public ?array $versions = null,
        public ?string $libraryKey = null,
        public array $people = [],
    ) {}
}
