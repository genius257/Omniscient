<?php

namespace App\Services\Catalog\Filters;

use App\Enums\MediaItemType;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;

/**
 * Tracks by the year of their album (tracks carry no year of their own).
 */
final class AlbumYearFilter extends RangeFilter
{
    public function __construct()
    {
        parent::__construct('year', 'Year', null, 1);
    }

    protected function constrain(Builder $items, ?float $min, ?float $max): void
    {
        $items->whereIn(new Expression('(media_items.library_id, media_items.parent_rating_key)'), function (Builder $query) use ($min, $max): void {
            $query->select(['fa.library_id', 'fa.rating_key'])
                ->from('media_items as fa')
                ->where('fa.type', MediaItemType::Album->value);

            if ($min !== null) {
                $query->where('fa.year', '>=', (int) ceil($min));
            }

            if ($max !== null) {
                $query->where('fa.year', '<=', (int) floor($max));
            }
        });
    }

    protected function bounds(Builder $items): array
    {
        /** @var object{low: mixed, high: mixed}|null $row */
        $row = (clone $items)
            ->join('media_items as fa', function (JoinClause $join): void {
                $join->on('fa.library_id', '=', 'media_items.library_id')->on('fa.rating_key', '=', 'media_items.parent_rating_key');
            })
            ->selectRaw('min(fa.year) as low, max(fa.year) as high')
            ->first();

        return $this->scaledBounds($row?->low, $row?->high, 1);
    }
}
