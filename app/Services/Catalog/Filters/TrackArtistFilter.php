<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * A track's artist: the track artist (`original_title`) or the album artist (`grandparent_title`), as Plex
 * tells them apart (SPEC Q38).
 */
final class TrackArtistFilter extends OptionsFilter
{
    public function __construct()
    {
        parent::__construct('artist', 'Artist', searchable: true);
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $items->where(function (Builder $query) use ($value): void {
            $query->whereIn('media_items.original_title', $value)->orWhereIn('media_items.grandparent_title', $value);
        });
    }

    protected function options(Builder $items, array $values): array
    {
        $counts = [];

        foreach ((clone $items)
            ->groupBy('media_items.grandparent_title', 'media_items.original_title')
            ->select(['media_items.grandparent_title as album_artist', 'media_items.original_title as track_artist'])
            ->selectRaw('count(*) as aggregate')
            ->get() as $row) {
            /** @var object{album_artist: string|null, track_artist: string|null, aggregate: int|string} $row */
            if ($row->album_artist !== null && $row->album_artist !== '') {
                $counts[$row->album_artist] = ($counts[$row->album_artist] ?? 0) + (int) $row->aggregate;
            }

            if ($row->track_artist !== null && $row->track_artist !== '' && $row->track_artist !== $row->album_artist) {
                $counts[$row->track_artist] = ($counts[$row->track_artist] ?? 0) + (int) $row->aggregate;
            }
        }

        $options = [];

        foreach ($counts as $name => $count) {
            $options[$name] = ['label' => (string) $name, 'count' => $count];
        }

        return $options;
    }
}
