<?php

namespace App\Support;

use App\Enums\MediaItemType;
use App\Models\MediaItem;

/**
 * The small card every catalog list shows for an item: library grids, item-page child grids, search results
 * and the search palette. One shape everywhere so the frontend has one tile component (`MediaCard` in
 * `resources/js/types/media.ts`).
 */
final class MediaCard
{
    /**
     * @return array{id: int, type: string, title: string, subtitle: string|null, href: string, thumbUrl: string|null, shape: 'poster'|'wide'|'square'|'round'}
     */
    public static function from(MediaItem $item): array
    {
        return [
            'id' => $item->id,
            'type' => $item->type->value,
            'title' => $item->title,
            'subtitle' => self::subtitle($item),
            'href' => route('items.show', $item, false),
            'thumbUrl' => $item->artworkUrl('thumb', 320),
            'shape' => self::shape($item->type),
        ];
    }

    /**
     * @return 'poster'|'wide'|'square'|'round'
     */
    public static function shape(MediaItemType $type): string
    {
        return match ($type) {
            MediaItemType::Movie, MediaItemType::Show, MediaItemType::Season => 'poster',
            MediaItemType::Episode => 'wide',
            MediaItemType::Artist => 'round',
            MediaItemType::Album, MediaItemType::Track => 'square',
        };
    }

    /**
     * The muted line under the title: the year for movies and shows, "Show · S01E05" for episodes, "Artist ·
     * 2019" for albums, "Artist · Album" for tracks.
     */
    public static function subtitle(MediaItem $item): ?string
    {
        $join = fn (?string ...$parts): ?string => implode(' · ', array_filter($parts, fn (?string $part): bool => $part !== null && $part !== '')) ?: null;

        return match ($item->type) {
            MediaItemType::Movie, MediaItemType::Show => $item->year !== null ? (string) $item->year : null,
            MediaItemType::Season => $item->leaf_count !== null ? self::count($item->leaf_count, 'episode') : null,
            MediaItemType::Episode => $join($item->grandparent_title, self::episodeNumber($item->parent_index, $item->index)),
            MediaItemType::Artist => $item->child_count !== null ? self::count($item->child_count, 'album') : null,
            MediaItemType::Album => $join($item->parent_title, $item->year !== null ? (string) $item->year : null),
            MediaItemType::Track => $join($item->original_title ?? $item->grandparent_title, $item->parent_title),
        };
    }

    /**
     * "S01E05", "S01" or null.
     */
    public static function episodeNumber(?int $season, ?int $episode): ?string
    {
        if ($season === null) {
            return null;
        }

        return sprintf('S%02d', $season).($episode !== null ? sprintf('E%02d', $episode) : '');
    }

    private static function count(int $count, string $noun): string
    {
        return number_format($count).' '.$noun.($count === 1 ? '' : 's');
    }
}
