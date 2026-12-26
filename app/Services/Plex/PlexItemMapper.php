<?php

namespace App\Services\Plex;

use App\Contracts\ServerItem;
use App\Contracts\ServerItemPage;
use App\Contracts\ServerItemPart;
use App\Contracts\ServerItemPerson;
use App\Contracts\ServerItemStream;
use App\Contracts\ServerItemVersion;
use App\Enums\MediaItemType;
use Carbon\CarbonImmutable;

/**
 * Turns Plex list and metadata responses into ServerItems. Parses defensively: numbers may arrive as strings,
 * booleans as 0/1, keys may be missing, and attributes every item shares may be hoisted onto the container.
 */
final class PlexItemMapper
{
    /**
     * Item attributes PMS may move onto the container when every item in it has the same value.
     */
    private const array HOISTED = ['parentRatingKey', 'grandparentRatingKey', 'parentTitle', 'grandparentTitle', 'parentIndex', 'librarySectionID'];

    /**
     * Providers read from Guid[] (for example imdb://tt0133093).
     */
    private const array PROVIDERS = ['imdb', 'tmdb', 'tvdb', 'mbid'];

    /**
     * Legacy agents whose item GUID holds a provider ID, e.g. com.plexapp.agents.imdb://tt0133093?lang=en.
     */
    private const array LEGACY_AGENTS = [
        'com.plexapp.agents.imdb' => 'imdb',
        'com.plexapp.agents.themoviedb' => 'tmdb',
        'com.plexapp.agents.thetvdb' => 'tvdb',
    ];

    /**
     * Tag lists of an item by the kind they are stored as. Lists may carry only some of them.
     */
    private const array TAGS = [
        'Genre' => ServerItem::GENRE,
        'Collection' => ServerItem::COLLECTION,
        'Style' => ServerItem::STYLE,
        'Mood' => ServerItem::MOOD,
        'Format' => ServerItem::FORMAT,
        'Subformat' => ServerItem::SUBFORMAT,
        'Country' => ServerItem::COUNTRY,
    ];

    /**
     * Cast and crew tags of an item's details, by the kind of person they list.
     */
    private const array PEOPLE = [
        'Role' => ServerItemPerson::ACTOR,
        'Director' => ServerItemPerson::DIRECTOR,
        'Writer' => ServerItemPerson::WRITER,
    ];

    /**
     * @param  array<array-key, mixed>  $container  a MediaContainer of /library/sections/{key}/all
     */
    public static function page(array $container, MediaItemType $type): ServerItemPage
    {
        return new ServerItemPage(
            items: self::items($container, $type),
            received: count(PlexValues::array($container['Metadata'] ?? null)),
            total: PlexValues::int($container['totalSize'] ?? null),
        );
    }

    /**
     * The container's items. With $type, items of other types are skipped.
     *
     * @param  array<array-key, mixed>  $container
     * @return list<ServerItem>
     */
    public static function items(array $container, ?MediaItemType $type = null): array
    {
        $hoisted = array_intersect_key($container, array_flip(self::HOISTED));
        $items = [];

        foreach (PlexValues::list($container, 'Metadata') as $metadata) {
            $item = self::item([...$hoisted, ...$metadata], $type);

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param  array<array-key, mixed>  $metadata
     */
    public static function item(array $metadata, ?MediaItemType $expectedType = null): ?ServerItem
    {
        $key = self::string($metadata, 'ratingKey');
        $type = MediaItemType::tryFrom(self::string($metadata, 'type') ?? '') ?? $expectedType;

        if ($key === null || $type === null || ($expectedType !== null && $type !== $expectedType)) {
            return null;
        }

        return new ServerItem(
            key: $key,
            type: $type,
            title: self::string($metadata, 'title') ?? '',
            parentKey: self::string($metadata, 'parentRatingKey'),
            grandparentKey: self::string($metadata, 'grandparentRatingKey'),
            guid: self::string($metadata, 'guid'),
            titleSort: self::string($metadata, 'titleSort'),
            originalTitle: self::string($metadata, 'originalTitle'),
            parentTitle: self::string($metadata, 'parentTitle'),
            grandparentTitle: self::string($metadata, 'grandparentTitle'),
            year: PlexValues::int($metadata['year'] ?? null),
            index: PlexValues::int($metadata['index'] ?? null),
            parentIndex: PlexValues::int($metadata['parentIndex'] ?? null),
            summary: self::string($metadata, 'summary'),
            contentRating: self::string($metadata, 'contentRating'),
            studio: self::string($metadata, 'studio'),
            originallyAvailableAt: self::date($metadata['originallyAvailableAt'] ?? null),
            duration: PlexValues::int($metadata['duration'] ?? null),
            leafCount: PlexValues::int($metadata['leafCount'] ?? null),
            childCount: PlexValues::int($metadata['childCount'] ?? null),
            audienceRating: self::number($metadata['audienceRating'] ?? null),
            ratingCount: PlexValues::int($metadata['ratingCount'] ?? null),
            thumb: self::string($metadata, 'thumb'),
            art: self::string($metadata, 'art'),
            addedAt: self::timestamp($metadata['addedAt'] ?? null),
            updatedAt: self::timestamp($metadata['updatedAt'] ?? null),
            externalIds: self::externalIds($metadata),
            tags: self::tagsByKind($metadata),
            versions: array_key_exists('Media', $metadata)
                ? array_map(self::version(...), PlexValues::list($metadata, 'Media'))
                : null,
            libraryKey: self::string($metadata, 'librarySectionID'),
            people: self::people($metadata),
        );
    }

    /**
     * External IDs from Guid[], then from a legacy agent's item GUID. A legacy GUID with a path names the
     * show, not the item (thetvdb://<show>/<season>/<episode>), so it gives a season or episode no ID.
     * local:// and com.plexapp.agents.none GUIDs (unmatched items) give none.
     *
     * @param  array<array-key, mixed>  $metadata
     * @return array<string, string> provider => ID
     */
    public static function externalIds(array $metadata): array
    {
        $ids = [];

        foreach (PlexValues::list($metadata, 'Guid') as $guid) {
            $parts = explode('://', PlexValues::string($guid['id'] ?? null) ?? '', 2);

            if (count($parts) === 2 && in_array($parts[0], self::PROVIDERS, true)) {
                self::addId($ids, $parts[0], $parts[1]);
            }
        }

        $own = PlexValues::string($metadata['guid'] ?? null) ?? '';

        if (preg_match('~^([a-z.]+)://([^/?#]+)([^?#]*)~i', $own, $matches) === 1) {
            $provider = self::LEGACY_AGENTS[strtolower($matches[1])] ?? null;

            if ($provider !== null && trim($matches[3], '/') === '') {
                self::addId($ids, $provider, $matches[2]);
            }
        }

        return $ids;
    }

    /**
     * The HDR format of a version, from its video stream: Dolby Vision when present, else PQ (smpte2084) is
     * HDR10 (HDR10+ when Plex names it in the stream title) and arib-std-b67 is HLG. Null for SDR or unknown.
     *
     * @param  array<array-key, mixed>  $videoStream
     */
    public static function hdr(array $videoStream): ?string
    {
        if (PlexValues::bool($videoStream['DOVIPresent'] ?? null)) {
            return 'dolby_vision';
        }

        $transfer = strtolower(self::string($videoStream, 'colorTrc') ?? '');
        $title = strtoupper((self::string($videoStream, 'displayTitle') ?? '').' '.(self::string($videoStream, 'extendedDisplayTitle') ?? ''));

        return match (true) {
            $transfer === 'smpte2084' && str_contains($title, 'HDR10+') => 'hdr10_plus',
            $transfer === 'smpte2084' => 'hdr10',
            $transfer === 'arib-std-b67' => 'hlg',
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $media
     */
    private static function version(array $media): ServerItemVersion
    {
        $parts = PlexValues::list($media, 'Part');
        $streams = [];
        $video = null;

        foreach ($parts as $part) {
            foreach (PlexValues::list($part, 'Stream') as $stream) {
                $mapped = self::stream($stream);

                if ($mapped === null) {
                    continue;
                }

                if ($mapped->type === ServerItemStream::VIDEO) {
                    $video ??= $stream;
                }

                // Stacked files (two or more parts) repeat the same streams; keep each once.
                $streams[serialize($mapped)] = $mapped;
            }
        }

        return new ServerItemVersion(
            id: PlexValues::int($media['id'] ?? null),
            videoResolution: self::string($media, 'videoResolution'),
            width: PlexValues::int($media['width'] ?? null),
            height: PlexValues::int($media['height'] ?? null),
            videoCodec: self::string($media, 'videoCodec'),
            videoProfile: self::string($media, 'videoProfile'),
            videoFrameRate: self::string($media, 'videoFrameRate'),
            hdr: $video === null ? null : self::hdr($video),
            audioCodec: self::string($media, 'audioCodec'),
            audioChannels: PlexValues::int($media['audioChannels'] ?? null),
            audioProfile: self::string($media, 'audioProfile'),
            bitrate: PlexValues::int($media['bitrate'] ?? null),
            container: self::string($media, 'container'),
            duration: PlexValues::int($media['duration'] ?? null),
            parts: array_map(fn (array $part): ServerItemPart => new ServerItemPart(
                id: PlexValues::int($part['id'] ?? null),
                file: self::string($part, 'file'),
                size: PlexValues::int($part['size'] ?? null),
                container: self::string($part, 'container'),
                duration: PlexValues::int($part['duration'] ?? null),
            ), $parts),
            streams: array_values($streams),
        );
    }

    /**
     * Video, audio and subtitle streams; others (lyrics) are skipped. A stream with a key but no index is a
     * sidecar file next to the video. Sample rate, bit depth, channel layout and loudness are read for audio
     * streams only.
     *
     * @param  array<array-key, mixed>  $stream
     */
    private static function stream(array $stream): ?ServerItemStream
    {
        $type = PlexValues::int($stream['streamType'] ?? null);

        if ($type !== ServerItemStream::VIDEO && $type !== ServerItemStream::AUDIO && $type !== ServerItemStream::SUBTITLE) {
            return null;
        }

        $audio = $type === ServerItemStream::AUDIO;

        return new ServerItemStream(
            type: $type,
            codec: self::string($stream, 'codec'),
            languageCode: self::string($stream, 'languageCode'),
            languageTag: self::string($stream, 'languageTag'),
            channels: $audio ? PlexValues::int($stream['channels'] ?? null) : null,
            isDefault: PlexValues::bool($stream['default'] ?? null),
            isExternal: self::string($stream, 'key') !== null && PlexValues::int($stream['index'] ?? null) === null,
            displayTitle: self::string($stream, 'displayTitle') ?? self::string($stream, 'extendedDisplayTitle'),
            title: self::trimmed($stream, 'title'),
            extendedDisplayTitle: self::string($stream, 'extendedDisplayTitle'),
            language: self::trimmed($stream, 'language'),
            profile: self::string($stream, 'profile'),
            bitrate: PlexValues::int($stream['bitrate'] ?? null),
            isForced: PlexValues::bool($stream['forced'] ?? null),
            isHearingImpaired: PlexValues::bool($stream['hearingImpaired'] ?? null),
            frameRate: $type === ServerItemStream::VIDEO ? self::number($stream['frameRate'] ?? null) : null,
            samplingRate: $audio ? PlexValues::int($stream['samplingRate'] ?? null) : null,
            bitDepth: $audio ? PlexValues::int($stream['bitDepth'] ?? null) : null,
            audioChannelLayout: $audio ? self::trimmed($stream, 'audioChannelLayout') : null,
            loudness: $audio ? self::number($stream['loudness'] ?? null) : null,
            loudnessRange: $audio ? self::number($stream['lra'] ?? null) : null,
            gain: $audio ? self::number($stream['gain'] ?? null) : null,
            albumGain: $audio ? self::number($stream['albumGain'] ?? null) : null,
            peak: $audio ? self::number($stream['peak'] ?? null) : null,
            albumPeak: $audio ? self::number($stream['albumPeak'] ?? null) : null,
        );
    }

    /**
     * Cast and crew from Role[] (actors, with the character in `role`), Director[] and Writer[], each in the
     * server's order. Entries without a name and repeats of the same person in the same part are skipped.
     *
     * @param  array<array-key, mixed>  $metadata
     * @return list<ServerItemPerson>
     */
    private static function people(array $metadata): array
    {
        $people = [];

        foreach (self::PEOPLE as $key => $kind) {
            $seen = [];

            foreach (PlexValues::list($metadata, $key) as $tag) {
                $name = self::trimmed($tag, 'tag');
                $role = $kind === ServerItemPerson::ACTOR ? self::trimmed($tag, 'role') : null;

                if ($name === null || isset($seen[$name."\0".$role])) {
                    continue;
                }

                $seen[$name."\0".$role] = true;
                $people[] = new ServerItemPerson($kind, $name, $role, self::string($tag, 'thumb'));
            }
        }

        return $people;
    }

    /**
     * @param  array<string, string>  $ids
     */
    private static function addId(array &$ids, string $provider, string $value): void
    {
        $value = strtolower(trim($value));

        $valid = match ($provider) {
            'imdb' => preg_match('/^tt\d{1,12}$/', $value) === 1,
            'tmdb', 'tvdb' => preg_match('/^\d{1,12}$/', $value) === 1,
            'mbid' => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) === 1,
            default => false,
        };

        if ($valid && ! isset($ids[$provider])) {
            $ids[$provider] = $value;
        }
    }

    /**
     * The item's tags by kind (see TAGS), leaving out kinds without values.
     *
     * @param  array<array-key, mixed>  $metadata
     * @return array<string, list<string>>
     */
    private static function tagsByKind(array $metadata): array
    {
        $tags = [];

        foreach (self::TAGS as $key => $kind) {
            $values = self::tags($metadata, $key);

            if ($values !== []) {
                $tags[$kind] = $values;
            }
        }

        return $tags;
    }

    /**
     * The distinct, trimmed values of one tag list, in the server's order.
     *
     * @param  array<array-key, mixed>  $metadata
     * @return list<string>
     */
    private static function tags(array $metadata, string $key): array
    {
        $tags = [];

        foreach (PlexValues::list($metadata, $key) as $tag) {
            $value = trim(PlexValues::string($tag['tag'] ?? null) ?? '');

            if ($value !== '' && ! in_array($value, $tags, true)) {
                $tags[] = $value;
            }
        }

        return $tags;
    }

    /**
     * A non-empty string attribute, else null.
     *
     * @param  array<array-key, mixed>  $values
     */
    private static function string(array $values, string $key): ?string
    {
        $value = PlexValues::string($values[$key] ?? null);

        return $value === null || trim($value) === '' ? null : $value;
    }

    /**
     * A string attribute without surrounding white space, or null when nothing is left.
     *
     * @param  array<array-key, mixed>  $values
     */
    private static function trimmed(array $values, string $key): ?string
    {
        $value = trim(PlexValues::string($values[$key] ?? null) ?? '');

        return $value === '' ? null : $value;
    }

    /**
     * A finite number (Plex sends some as strings, for example "-9.21"), else null.
     */
    private static function number(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    private static function timestamp(mixed $value): ?CarbonImmutable
    {
        $seconds = PlexValues::int($value);

        return $seconds === null || $seconds <= 0 ? null : CarbonImmutable::createFromTimestamp($seconds, 'UTC');
    }

    /**
     * "YYYY-MM-DD" (anything after the date is ignored), or null when it is not a real date.
     */
    private static function date(mixed $value): ?string
    {
        $value = PlexValues::string($value) ?? '';

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $matches) !== 1 || ! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }

        return "{$matches[1]}-{$matches[2]}-{$matches[3]}";
    }
}
