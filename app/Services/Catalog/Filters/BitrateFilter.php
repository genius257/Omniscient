<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * A version's overall bitrate (stored in kb/s): Mb/s for video, kb/s for music.
 */
final class BitrateFilter extends RangeFilter
{
    /**
     * @param  int  $kilobitsPerUnit  1000 for Mb/s, 1 for kb/s
     */
    public function __construct(private readonly int $kilobitsPerUnit)
    {
        parent::__construct('bitrate', 'Bitrate', $kilobitsPerUnit === 1 ? 'kb/s' : 'Mb/s', $kilobitsPerUnit === 1 ? 1 : 0.1);
    }

    protected function constrain(Builder $items, ?float $min, ?float $max): void
    {
        $items->whereIn('media_items.id', function (Builder $query) use ($min, $max): void {
            $query->select('fv.media_item_id')->from('media_versions as fv');

            if ($min !== null) {
                $query->where('fv.bitrate', '>=', $min * $this->kilobitsPerUnit);
            }

            if ($max !== null) {
                $query->where('fv.bitrate', '<=', $max * $this->kilobitsPerUnit);
            }
        });
    }

    protected function bounds(Builder $items): array
    {
        /** @var object{low: mixed, high: mixed}|null $row */
        $row = (clone $items)
            ->join('media_versions as fv', 'fv.media_item_id', '=', 'media_items.id')
            ->selectRaw('min(fv.bitrate) as low, max(fv.bitrate) as high')
            ->first();

        return $this->scaledBounds($row?->low, $row?->high, $this->kilobitsPerUnit);
    }
}
