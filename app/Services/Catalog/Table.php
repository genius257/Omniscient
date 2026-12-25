<?php

namespace App\Services\Catalog;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Models\MediaVersion;
use App\Support\MediaCard;

/**
 * The table view of a library tab: its columns and each item's cells as display strings.
 */
final class Table
{
    /**
     * @var array<string, array{0: string, 1: 'start'|'end'}>
     */
    private const array COLUMNS = [
        'title' => ['Title', 'start'],
        'year' => ['Year', 'end'],
        'resolution' => ['Resolution', 'start'],
        'hdr' => ['HDR', 'start'],
        'video' => ['Video', 'start'],
        'audio' => ['Audio', 'start'],
        'size' => ['Size', 'end'],
        'added' => ['Added', 'start'],
        'seasons' => ['Seasons', 'end'],
        'episodes' => ['Episodes', 'end'],
        'content_rating' => ['Content rating', 'start'],
        'show' => ['Show', 'start'],
        'episode' => ['Episode', 'start'],
        'aired' => ['Aired', 'start'],
        'albums' => ['Albums', 'end'],
        'artist' => ['Artist', 'start'],
        'tracks' => ['Tracks', 'end'],
        'album' => ['Album', 'start'],
        'duration' => ['Duration', 'end'],
        'format' => ['Format', 'start'],
    ];

    /**
     * @return list<string>
     */
    public static function keysFor(MediaItemType $type): array
    {
        return match ($type) {
            MediaItemType::Movie => ['title', 'year', 'resolution', 'hdr', 'video', 'audio', 'size', 'added'],
            MediaItemType::Show => ['title', 'year', 'seasons', 'episodes', 'content_rating', 'added'],
            MediaItemType::Episode => ['show', 'episode', 'title', 'aired', 'resolution', 'video', 'audio', 'size'],
            MediaItemType::Artist => ['title', 'albums', 'added'],
            MediaItemType::Album => ['title', 'artist', 'year', 'tracks', 'added'],
            MediaItemType::Track => ['title', 'artist', 'album', 'duration', 'format', 'added'],
            MediaItemType::Season => ['title'],
        };
    }

    /**
     * @return list<array{key: string, label: string, sort: string|null, align: 'start'|'end'}>
     */
    public static function columns(MediaItemType $type): array
    {
        $sorts = Sorts::valuesFor($type);

        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => self::COLUMNS[$key][0],
            'sort' => in_array($key, $sorts, true) ? $key : null,
            'align' => self::COLUMNS[$key][1],
        ], self::keysFor($type));
    }

    /**
     * The item's cells, keyed by column. Version cells describe the best version (highest resolution, then
     * bitrate); the size is all of the item's files together.
     *
     * @param  list<MediaVersion>  $versions  the item's versions, each with `total_size` (its parts' summed size)
     * @return array<string, string|null>
     */
    public static function cells(MediaItem $item, array $versions, string $timezone): array
    {
        $best = self::best($versions);
        $size = 0;

        foreach ($versions as $version) {
            $size += (int) $version->getAttribute('total_size');
        }

        $cells = [];

        foreach (self::keysFor($item->type) as $key) {
            $cells[$key] = match ($key) {
                'title' => $item->title,
                'year' => $item->year !== null ? (string) $item->year : null,
                'resolution' => Format::resolution($best?->video_resolution),
                'hdr' => Format::hdr($best?->hdr),
                'video' => Format::codec($best?->video_codec),
                'audio' => Format::audio($best?->audio_codec, $best?->audio_channels),
                'size' => $versions === [] ? null : Format::size($size),
                'added' => Format::date($item->plex_added_at, $timezone),
                'seasons', 'albums' => Format::number($item->child_count),
                'episodes', 'tracks' => Format::number($item->leaf_count),
                'content_rating' => $item->content_rating,
                'show' => $item->grandparent_title,
                'episode' => MediaCard::episodeNumber($item->parent_index, $item->index),
                'aired' => Format::date($item->originally_available_at),
                'artist' => $item->type === MediaItemType::Track ? $item->original_title ?? $item->grandparent_title : $item->parent_title,
                'album' => $item->parent_title,
                'duration' => $item->type === MediaItemType::Track ? Format::clock($item->duration) : Format::duration($item->duration),
                'format' => Format::format($best?->audio_codec, $best?->bitrate),
                default => null,
            };
        }

        return $cells;
    }

    /**
     * @param  list<MediaVersion>  $versions
     */
    private static function best(array $versions): ?MediaVersion
    {
        $rank = array_flip(array_reverse(Format::resolutionValues()));
        $best = null;

        foreach ($versions as $version) {
            $key = [$rank[strtolower($version->video_resolution ?? '')] ?? -1, $version->bitrate ?? 0];

            if ($best === null || $key > $best[0]) {
                $best = [$key, $version];
            }
        }

        return $best[1] ?? null;
    }
}
