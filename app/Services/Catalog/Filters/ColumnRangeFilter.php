<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * A range over a whole-number column of the item itself, for example the year.
 */
final class ColumnRangeFilter extends RangeFilter
{
    /**
     * @param  literal-string  $column
     */
    public function __construct(string $key, string $label, private readonly string $column)
    {
        parent::__construct($key, $label, null, 1);
    }

    protected function constrain(Builder $items, ?float $min, ?float $max): void
    {
        $column = "media_items.{$this->column}";

        if ($min !== null) {
            $items->where($column, '>=', (int) ceil($min));
        }

        if ($max !== null) {
            $items->where($column, '<=', (int) floor($max));
        }
    }

    protected function bounds(Builder $items): array
    {
        $column = "media_items.{$this->column}";
        /** @var object{low: mixed, high: mixed}|null $row */
        $row = (clone $items)->select(new Expression("min({$column}) as low, max({$column}) as high"))->first();

        return $this->scaledBounds($row?->low, $row?->high, 1);
    }
}
