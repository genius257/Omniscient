<?php

namespace App\Services\Catalog\Filters;

use App\Services\Catalog\Format;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * File size in GB: an item matches when any of its versions (all of the version's parts together) is in
 * the range.
 *
 * Unlike the other relation filters this one is a correlated subquery: summing the parts of the items in
 * scope through the (media_item_id) index is much cheaper than grouping every part in the database.
 */
final class SizeFilter extends RangeFilter
{
    public function __construct()
    {
        parent::__construct('size', 'File size', 'GB', 0.1);
    }

    protected function constrain(Builder $items, ?float $min, ?float $max): void
    {
        $items->whereExists(function (Builder $query) use ($min, $max): void {
            $query->selectRaw('1')
                ->from('media_parts as fp')
                ->whereColumn('fp.media_item_id', 'media_items.id')
                ->groupBy('fp.media_version_id');

            if ($min !== null) {
                $query->havingRaw('sum(fp.size) >= ?', [Format::gigabytesToBytes($min)]);
            }

            if ($max !== null) {
                $query->havingRaw('sum(fp.size) <= ?', [Format::gigabytesToBytes($max)]);
            }
        });
    }

    protected function bounds(Builder $items): array
    {
        $sizes = (clone $items)
            ->join('media_parts as fp', 'fp.media_item_id', '=', 'media_items.id')
            ->groupBy('fp.media_version_id')
            ->selectRaw('sum(fp.size) as version_size');

        /** @var object{low: mixed, high: mixed}|null $row */
        $row = DB::query()->fromSub($sizes, 'fz')->selectRaw('min(fz.version_size) as low, max(fz.version_size) as high')->first();

        return $this->scaledBounds($row?->low, $row?->high, Format::BYTES_PER_GB);
    }
}
