<?php

namespace App\Services\Sync;

use App\Contracts\ServerItem;
use App\Contracts\ServerItemVersion;
use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemExternalId;
use App\Models\MediaItemPerson;
use App\Models\MediaItemTag;
use App\Models\MediaPart;
use App\Models\MediaStream;
use App\Models\MediaVersion;
use App\Models\SyncRun;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Writes server items into the local index in bulk (portable across SQLite, MariaDB/MySQL and PostgreSQL).
 * Callers wrap each call in a transaction together with the run's progress.
 */
class IndexWriter
{
    /** Rows per INSERT, well below every driver's bound-parameter limit. */
    private const int ROWS_PER_INSERT = 250;

    /** Values per whereIn() list. */
    public const int MAX_WHERE_IN = 500;

    private const int MAX_INT = 2147483647;

    private const int MAX_SMALL_INT = 32767;

    private const int MAX_TINY_INT = 255;

    /**
     * Tag kinds a list writes. The others (styles, moods, release types, countries) are written only from
     * details: lists may lack them, and a list step must not remove what the last details read stored.
     */
    private const array LISTED_TAG_KINDS = [ServerItem::GENRE, ServerItem::COLLECTION];

    /** TEXT columns hold 65,535 bytes on MariaDB/MySQL. */
    private const int MAX_TEXT_BYTES = 65535;

    private const string DATE_TIME = 'Y-m-d H:i:s';

    /**
     * Upsert one listed page of items of one type and mark them seen by the run. New and changed items (Plex's
     * updatedAt differs) get their external IDs, genres and collections replaced; of types with a details read
     * they are flagged `needs_details`, as are movies, episodes and tracks whose list shows other files than
     * the stored ones. Versions, other tag kinds and the rating count come only from details. Merge keys of
     * children come from their parents, which are listed first.
     *
     * @param  list<ServerItem>  $items
     * @return array{added: int, updated: int}
     */
    public function writeListed(Library $library, SyncRun $run, MediaItemType $type, array $items): array
    {
        $items = self::unique(array_filter($items, fn (ServerItem $item): bool => $item->type === $type));

        if ($items === []) {
            return ['added' => 0, 'updated' => 0];
        }

        /** @var Collection<array-key, MediaItem> $existing */
        $existing = new Collection;

        foreach (self::chunks(array_keys($items)) as $ratingKeys) {
            $existing = $existing->merge(MediaItem::query()
                ->where('library_id', $library->id)
                ->whereIn('rating_key', array_map(strval(...), $ratingKeys))
                ->get(['id', 'rating_key', 'plex_updated_at', 'details_synced_at']));
        }

        $existing = $existing->keyBy('rating_key');

        $this->upsert($library, $run, $items, fromDetails: false);

        $ids = $existing->map(fn (MediaItem $item): int => $item->id)->all()
            + $this->ids($library, array_keys(array_diff_key($items, $existing->all())));
        $filesChanged = $type->readsDetails() && $type->hasFiles()
            ? $this->itemsWithChangedFiles($items, $existing->whereNotNull('details_synced_at')->pluck('id', 'rating_key')->all())
            : [];
        $added = 0;
        $updated = 0;
        $refresh = [];

        foreach ($items as $item) {
            $stored = $existing->get($item->key);

            if ($stored === null) {
                $added++;
            } elseif ($stored->plex_updated_at?->getTimestamp() !== $item->updatedAt?->getTimestamp() || isset($filesChanged[$stored->id])) {
                $updated++;
            } elseif ($item->updatedAt !== null) {
                continue;
            }

            if (isset($ids[$item->key])) {
                $refresh[$ids[$item->key]] = $item;
            }
        }

        if ($type->readsDetails()) {
            foreach (self::chunks(array_keys($refresh)) as $chunk) {
                MediaItem::query()->whereIn('id', $chunk)->update(['needs_details' => true]);
            }
        }

        $this->replaceExternalIds($refresh);
        $this->replaceTags($refresh, self::LISTED_TAG_KINDS);

        return ['added' => $added, 'updated' => $updated];
    }

    /**
     * Store the full details of items already in the library's index and mark them seen by the run: fields,
     * merge keys, external IDs, every kind of tag and cast and crew, plus versions with parts and streams for
     * types with files. People are only written from details: lists may carry just some of them. Items the
     * index does not have, of a type the library does not hold, or that the server places in another library
     * are left out (a sweep then removes them). Written items are no longer flagged `needs_details`.
     *
     * @param  list<ServerItem>  $items
     * @param  CarbonInterface  $readAt  when the details were asked for (a change after that is read next time)
     */
    public function writeDetails(Library $library, SyncRun $run, array $items, CarbonInterface $readAt): void
    {
        $types = MediaItemType::forLibrary($library->type);
        $items = self::unique(array_filter($items, fn (ServerItem $item): bool => in_array($item->type, $types, true)
            && ($item->libraryKey === null || $item->libraryKey === $library->key)));
        $ids = $this->ids($library, array_keys($items));
        $detailed = [];

        foreach ($items as $item) {
            if (isset($ids[$item->key])) {
                $detailed[$ids[$item->key]] = $item;
            }
        }

        if ($detailed === []) {
            return;
        }

        foreach ($types as $type) {
            $this->upsert($library, $run, array_filter($detailed, fn (ServerItem $item): bool => $item->type === $type), fromDetails: true);
        }

        $this->replaceExternalIds($detailed);
        $this->replaceTags($detailed);
        $this->replacePeople($detailed);
        $this->replaceVersions(array_map(
            fn (ServerItem $item): array => $item->versions ?? [],
            array_filter($detailed, fn (ServerItem $item): bool => $item->type->hasFiles()),
        ));

        foreach (self::chunks(array_keys($detailed)) as $chunk) {
            MediaItem::query()->whereIn('id', $chunk)->update(['details_synced_at' => $readAt, 'needs_details' => false]);
        }
    }

    /**
     * Insert or update items (all of one type) by rating key, with merge keys built on their parents' stored
     * keys, and mark them seen by the run. When a show's or album's merge key changes, its children's keys
     * are rebuilt too. Fields only details are known to carry (the rating count) are left alone by lists.
     *
     * @param  array<array-key, ServerItem>  $items
     */
    private function upsert(Library $library, SyncRun $run, array $items, bool $fromDetails): void
    {
        $first = reset($items);

        if ($first === false) {
            return;
        }

        $parentMergeKeys = $this->parentMergeKeys($library, $items);
        $storedMergeKeys = MergeKeys::isParentType($first->type) ? $this->mergeKeys($library, array_keys($items)) : [];
        $changedMergeKeys = [];
        $rows = [];

        foreach ($items as $item) {
            $parentKey = MergeKeys::parentKeyOf($item);
            $mergeKey = MergeKeys::for($item, $parentKey === null ? null : ($parentMergeKeys[$parentKey] ?? null));
            $rows[] = $this->itemRow($library, $run, $item, $mergeKey, $fromDetails);

            if (array_key_exists($item->key, $storedMergeKeys) && $storedMergeKeys[$item->key] !== $mergeKey) {
                $changedMergeKeys[$item->key] = $mergeKey;
            }
        }

        $updateColumns = array_values(array_diff(array_keys($rows[0]), ['library_id', 'rating_key']));

        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            MediaItem::query()->upsert($chunk, ['library_id', 'rating_key'], $updateColumns);
        }

        $this->rebuildChildMergeKeys($library, $changedMergeKeys);
    }

    /**
     * Rebuild the merge keys of the seasons, episodes and tracks of shows and albums whose own key changed
     * (for example after an item was matched again), so children the server does not list again still merge.
     *
     * @param  array<array-key, string|null>  $parentMergeKeys  parent rating key => its new merge key
     */
    private function rebuildChildMergeKeys(Library $library, array $parentMergeKeys): void
    {
        foreach (array_chunk($parentMergeKeys, self::MAX_WHERE_IN, true) as $parents) {
            $ratingKeys = array_map(strval(...), array_keys($parents));

            MediaItem::query()
                ->where('library_id', $library->id)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query
                        ->whereIn('type', [MediaItemType::Season, MediaItemType::Track])
                        ->whereIn('parent_rating_key', $ratingKeys))
                    ->orWhere(fn (Builder $query) => $query
                        ->where('type', MediaItemType::Episode)
                        ->whereIn('grandparent_rating_key', $ratingKeys)))
                ->select(['id', 'library_id', 'rating_key', 'type', 'title', 'parent_rating_key', 'grandparent_rating_key', 'index', 'parent_index', 'merge_key'])
                ->chunkById(self::ROWS_PER_INSERT, function (Collection $children) use ($parents): void {
                    $rows = [];

                    foreach ($children as $child) {
                        $parentKey = $child->type === MediaItemType::Episode ? $child->grandparent_rating_key : $child->parent_rating_key;
                        $mergeKey = MergeKeys::child($child->type, $parents[$parentKey ?? ''] ?? null, $child->index, $child->parent_index);

                        if ($mergeKey !== $child->merge_key) {
                            $rows[] = [
                                'library_id' => $child->library_id,
                                'rating_key' => $child->rating_key,
                                'type' => $child->type->value,
                                'title' => $child->title,
                                'merge_key' => $mergeKey,
                            ];
                        }
                    }

                    if ($rows !== []) {
                        MediaItem::query()->upsert($rows, ['library_id', 'rating_key'], ['merge_key']);
                    }
                });
        }
    }

    /**
     * @param  array<int, ServerItem>  $items  keyed by media item id
     */
    private function replaceExternalIds(array $items): void
    {
        if ($items === []) {
            return;
        }

        foreach (self::chunks(array_keys($items)) as $chunk) {
            MediaItemExternalId::query()->whereIn('media_item_id', $chunk)->delete();
        }

        $rows = [];

        foreach ($items as $id => $item) {
            foreach ($item->externalIds as $provider => $value) {
                $rows[] = ['media_item_id' => $id, 'provider' => $provider, 'value' => $value];
            }
        }

        self::insert(MediaItemExternalId::class, $rows);
    }

    /**
     * Replace the tags of the given items: every kind, or only the given kinds (the others are kept).
     *
     * @param  array<int, ServerItem>  $items  keyed by media item id
     * @param  list<string>|null  $kinds
     */
    private function replaceTags(array $items, ?array $kinds = null): void
    {
        if ($items === []) {
            return;
        }

        foreach (self::chunks(array_keys($items)) as $chunk) {
            MediaItemTag::query()
                ->whereIn('media_item_id', $chunk)
                ->when($kinds !== null, fn (Builder $query) => $query->whereIn('kind', $kinds ?? []))
                ->delete();
        }

        $rows = [];

        foreach ($items as $id => $item) {
            $tags = $kinds === null ? $item->tags : array_intersect_key($item->tags, array_flip($kinds));

            foreach ($tags as $kind => $values) {
                foreach ($values as $value) {
                    $rows[] = ['media_item_id' => $id, 'kind' => $kind, 'value' => self::text($value, 255)];
                }
            }
        }

        self::insert(MediaItemTag::class, $rows);
    }

    /**
     * Replace the cast and crew of the given items. Positions count from 0 within each kind, in the server's
     * order.
     *
     * @param  array<int, ServerItem>  $items  keyed by media item id
     */
    private function replacePeople(array $items): void
    {
        if ($items === []) {
            return;
        }

        foreach (self::chunks(array_keys($items)) as $chunk) {
            MediaItemPerson::query()->whereIn('media_item_id', $chunk)->delete();
        }

        $rows = [];

        foreach ($items as $id => $item) {
            $positions = [];

            foreach ($item->people as $person) {
                $position = $positions[$person->kind] ?? 0;
                $positions[$person->kind] = $position + 1;

                $rows[] = [
                    'media_item_id' => $id,
                    'kind' => $person->kind,
                    'name' => self::text($person->name, 255),
                    'role' => self::text($person->role, 255),
                    'thumb' => self::exact($person->thumb, 500),
                    'position' => min($position, self::MAX_SMALL_INT),
                ];
            }
        }

        self::insert(MediaItemPerson::class, $rows);
    }

    /**
     * Replace the versions of the given items (their parts and streams go with them). Versions are matched
     * back to their new row IDs by the server's own media ID; versions without one are inserted one by one.
     *
     * @param  array<int, list<ServerItemVersion>>  $versionsByItem  keyed by media item id
     */
    private function replaceVersions(array $versionsByItem): void
    {
        if ($versionsByItem === []) {
            return;
        }

        $itemIds = self::chunks(array_keys($versionsByItem));

        foreach ($itemIds as $chunk) {
            MediaVersion::query()->whereIn('media_item_id', $chunk)->delete();
        }

        /** @var array<string, array{0: int, 1: ServerItemVersion}> $keyed */
        $keyed = [];
        /** @var list<array{0: int, 1: ServerItemVersion}> $unkeyed */
        $unkeyed = [];

        foreach ($versionsByItem as $itemId => $versions) {
            foreach ($versions as $version) {
                if ($version->id === null) {
                    $unkeyed[] = [$itemId, $version];
                } else {
                    $keyed["{$itemId}:{$version->id}"] ??= [$itemId, $version];
                }
            }
        }

        self::insert(MediaVersion::class, array_map(fn (array $entry): array => self::versionRow($entry[0], $entry[1]), array_values($keyed)));

        $stored = [];

        foreach ($itemIds as $chunk) {
            foreach (MediaVersion::query()->whereIn('media_item_id', $chunk)->whereNotNull('plex_media_id')->get(['id', 'media_item_id', 'plex_media_id']) as $version) {
                $stored["{$version->media_item_id}:{$version->plex_media_id}"] = $version->id;
            }
        }

        /** @var list<array{0: int, 1: int, 2: ServerItemVersion}> $written version id, media item id, version */
        $written = [];

        foreach ($keyed as $key => [$itemId, $version]) {
            if (isset($stored[$key])) {
                $written[] = [$stored[$key], $itemId, $version];
            }
        }

        foreach ($unkeyed as [$itemId, $version]) {
            $written[] = [(int) MediaVersion::query()->insertGetId(self::versionRow($itemId, $version)), $itemId, $version];
        }

        $parts = [];
        $streams = [];

        foreach ($written as [$versionId, $itemId, $version]) {
            foreach ($version->parts as $part) {
                $parts[] = [
                    'media_version_id' => $versionId,
                    'media_item_id' => $itemId,
                    'plex_part_id' => self::number($part->id, PHP_INT_MAX),
                    'file' => self::bytes($part->file),
                    'size' => self::number($part->size, PHP_INT_MAX),
                    'container' => self::text($part->container, 20),
                    'duration' => self::number($part->duration, self::MAX_INT),
                ];
            }

            foreach ($version->streams as $stream) {
                $streams[] = [
                    'media_version_id' => $versionId,
                    'stream_type' => $stream->type,
                    'codec' => self::text($stream->codec, 30),
                    'language_code' => self::exact($stream->languageCode, 10),
                    'language_tag' => self::exact($stream->languageTag, 20),
                    'channels' => self::number($stream->channels, self::MAX_TINY_INT),
                    'is_default' => $stream->isDefault,
                    'is_external' => $stream->isExternal,
                    'display_title' => self::text($stream->displayTitle, 255),
                    'title' => self::text($stream->title, 255),
                    'extended_display_title' => self::text($stream->extendedDisplayTitle, 255),
                    'language' => self::text($stream->language, 50),
                    'profile' => self::text($stream->profile, 50),
                    'bitrate' => self::number($stream->bitrate, self::MAX_INT),
                    'is_forced' => $stream->isForced,
                    'is_hearing_impaired' => $stream->isHearingImpaired,
                    'frame_rate' => $stream->frameRate !== null && $stream->frameRate > 0 && $stream->frameRate < 1000 ? round($stream->frameRate, 3) : null,
                    'sampling_rate' => self::number($stream->samplingRate, self::MAX_INT),
                    'bit_depth' => self::number($stream->bitDepth, self::MAX_TINY_INT),
                    'audio_channel_layout' => self::exact($stream->audioChannelLayout, 30),
                    'loudness' => self::decimal($stream->loudness, 1000, 2),
                    'loudness_range' => self::decimal($stream->loudnessRange, 1000, 2),
                    'gain' => self::decimal($stream->gain, 1000, 2),
                    'album_gain' => self::decimal($stream->albumGain, 1000, 2),
                    'peak' => self::decimal($stream->peak, 100, 6, signed: false),
                    'album_peak' => self::decimal($stream->albumPeak, 100, 6, signed: false),
                ];
            }
        }

        self::insert(MediaPart::class, $parts);
        self::insert(MediaStream::class, $streams);
    }

    /**
     * Movies, episodes and tracks (with details read before) whose listed part IDs differ from the stored ones,
     * for example after a file was upgraded or a version added.
     *
     * @param  array<array-key, ServerItem>  $items  keyed by rating key
     * @param  array<array-key, int>  $storedIds  rating key => media item id
     * @return array<int, true> keyed by media item id
     */
    private function itemsWithChangedFiles(array $items, array $storedIds): array
    {
        if ($storedIds === []) {
            return [];
        }

        $storedParts = [];

        foreach (self::chunks($storedIds) as $chunk) {
            foreach (MediaPart::query()->whereIn('media_item_id', $chunk)->get(['media_item_id', 'plex_part_id']) as $part) {
                $storedParts[$part->media_item_id][] = (int) $part->plex_part_id;
            }
        }

        $changed = [];

        foreach ($storedIds as $ratingKey => $id) {
            $versions = ($items[$ratingKey] ?? null)?->versions;

            if ($versions === null) {
                continue;
            }

            $listed = [];

            foreach ($versions as $version) {
                foreach ($version->parts as $part) {
                    $listed[] = (int) $part->id;
                }
            }

            $stored = $storedParts[$id] ?? [];
            sort($listed);
            sort($stored);

            if ($listed !== $stored) {
                $changed[$id] = true;
            }
        }

        return $changed;
    }

    /**
     * Merge keys of the parents (shows, albums) the items' keys build on, by rating key.
     *
     * @param  array<array-key, ServerItem>  $items
     * @return array<array-key, string|null>
     */
    private function parentMergeKeys(Library $library, array $items): array
    {
        return $this->mergeKeys($library, array_values(array_unique(array_filter(array_map(MergeKeys::parentKeyOf(...), $items), is_string(...)))));
    }

    /**
     * Stored merge keys of the library's items with the given rating keys.
     *
     * @param  list<array-key>  $ratingKeys
     * @return array<array-key, string|null> rating key => merge key
     */
    private function mergeKeys(Library $library, array $ratingKeys): array
    {
        $keys = [];

        foreach (self::chunks($ratingKeys) as $chunk) {
            foreach (MediaItem::query()->where('library_id', $library->id)->whereIn('rating_key', array_map(strval(...), $chunk))->get(['rating_key', 'merge_key']) as $item) {
                $keys[$item->rating_key] = $item->merge_key;
            }
        }

        return $keys;
    }

    /**
     * @param  list<array-key>  $ratingKeys
     * @return array<array-key, int> rating key => media item id
     */
    private function ids(Library $library, array $ratingKeys): array
    {
        $ids = [];

        foreach (self::chunks($ratingKeys) as $chunk) {
            foreach (MediaItem::query()->where('library_id', $library->id)->whereIn('rating_key', array_map(strval(...), $chunk))->get(['id', 'rating_key']) as $item) {
                $ids[$item->rating_key] = $item->id;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function itemRow(Library $library, SyncRun $run, ServerItem $item, ?string $mergeKey, bool $fromDetails): array
    {
        $rating = $item->audienceRating;

        return [
            'library_id' => $library->id,
            'rating_key' => $item->key,
            'type' => $item->type->value,
            'parent_rating_key' => self::exact($item->parentKey, 20),
            'grandparent_rating_key' => self::exact($item->grandparentKey, 20),
            'guid' => self::exact($item->guid, 255),
            'merge_key' => $mergeKey,
            'title' => self::text($item->title, 500) ?? '',
            'title_sort' => self::text($item->titleSort, 500),
            'original_title' => self::text($item->originalTitle, 500),
            'parent_title' => self::text($item->parentTitle, 500),
            'grandparent_title' => self::text($item->grandparentTitle, 500),
            'year' => self::number($item->year, self::MAX_SMALL_INT),
            'index' => self::number($item->index, self::MAX_INT),
            'parent_index' => self::number($item->parentIndex, self::MAX_INT),
            'summary' => self::bytes($item->summary),
            'content_rating' => self::text($item->contentRating, 50),
            'studio' => self::text($item->studio, 255),
            'originally_available_at' => $item->originallyAvailableAt,
            'duration' => self::number($item->duration, self::MAX_INT),
            'leaf_count' => self::number($item->leafCount, self::MAX_INT),
            'child_count' => self::number($item->childCount, self::MAX_INT),
            'audience_rating' => $rating !== null && $rating >= 0 && $rating < 99.95 ? round($rating, 1) : null,
            'thumb' => self::exact($item->thumb, 255),
            'art' => self::exact($item->art, 255),
            'plex_added_at' => $item->addedAt?->format(self::DATE_TIME),
            'plex_updated_at' => $item->updatedAt?->format(self::DATE_TIME),
            'last_seen_run_id' => $run->id,
            ...$fromDetails ? ['rating_count' => self::number($item->ratingCount, self::MAX_INT)] : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function versionRow(int $itemId, ServerItemVersion $version): array
    {
        return [
            'media_item_id' => $itemId,
            'plex_media_id' => self::number($version->id, PHP_INT_MAX),
            'video_resolution' => self::text($version->videoResolution, 20),
            'width' => self::number($version->width, self::MAX_SMALL_INT),
            'height' => self::number($version->height, self::MAX_SMALL_INT),
            'video_codec' => self::text($version->videoCodec, 30),
            'video_profile' => self::text($version->videoProfile, 50),
            'video_frame_rate' => self::text($version->videoFrameRate, 20),
            'hdr' => $version->hdr,
            'audio_codec' => self::text($version->audioCodec, 30),
            'audio_channels' => self::number($version->audioChannels, self::MAX_TINY_INT),
            'audio_profile' => self::text($version->audioProfile, 50),
            'bitrate' => self::number($version->bitrate, self::MAX_INT),
            'container' => self::text($version->container, 20),
            'duration' => self::number($version->duration, self::MAX_INT),
        ];
    }

    /**
     * One item per rating key (the last one wins), keyed by it (PHP turns numeric keys into ints).
     *
     * @param  array<array-key, ServerItem>  $items
     * @return array<array-key, ServerItem>
     */
    private static function unique(array $items): array
    {
        $unique = [];

        foreach ($items as $item) {
            if (strlen($item->key) <= 20) {
                $unique[$item->key] = $item;
            }
        }

        return $unique;
    }

    /**
     * Values split into whereIn() lists of at most MAX_WHERE_IN.
     *
     * @template TValue
     *
     * @param  array<array-key, TValue>  $values
     * @return list<list<TValue>>
     */
    public static function chunks(array $values): array
    {
        return array_chunk(array_values($values), self::MAX_WHERE_IN);
    }

    /**
     * @param  class-string<MediaItemExternalId|MediaItemTag|MediaItemPerson|MediaVersion|MediaPart|MediaStream>  $model
     * @param  list<array<string, mixed>>  $rows
     */
    private static function insert(string $model, array $rows): void
    {
        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            $model::query()->insert($chunk);
        }
    }

    /**
     * Human text, cut to the column length.
     */
    private static function text(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }

    /**
     * An identifier or path that is useless when cut: null when it does not fit.
     */
    private static function exact(?string $value, int $length): ?string
    {
        return $value !== null && mb_strlen($value) <= $length ? $value : null;
    }

    /**
     * Long text for a TEXT column, cut on a character boundary.
     */
    private static function bytes(?string $value): ?string
    {
        return $value === null ? null : mb_strcut($value, 0, self::MAX_TEXT_BYTES);
    }

    /**
     * A whole number within the column's range (0 to $max), else null.
     */
    private static function number(?int $value, int $max): ?int
    {
        return $value !== null && $value >= 0 && $value <= $max ? $value : null;
    }

    /**
     * A number rounded to the column's decimal places, or null when it does not fit (its size must stay below
     * $limit; unsigned columns take no negative numbers).
     */
    private static function decimal(?float $value, int $limit, int $places, bool $signed = true): ?float
    {
        if ($value === null || ! is_finite($value) || (! $signed && $value < 0)) {
            return null;
        }

        $rounded = round($value, $places);

        return abs($rounded) < $limit ? $rounded : null;
    }
}
