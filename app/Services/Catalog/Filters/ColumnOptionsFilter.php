<?php

namespace App\Services\Catalog\Filters;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * Options from a column of the item itself, for example the content rating or an album's artist.
 */
final class ColumnOptionsFilter extends OptionsFilter
{
    /**
     * @param  (Closure(string): string)|null  $labeler
     */
    public function __construct(string $key, string $label, private readonly string $column, bool $searchable = false, private readonly ?Closure $labeler = null)
    {
        parent::__construct($key, $label, $searchable);
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $items->whereIn("media_items.{$this->column}", $value);
    }

    protected function options(Builder $items, array $values): array
    {
        $column = "media_items.{$this->column}";

        return $this->counted((clone $items)
            ->whereNotNull($column)
            ->groupBy($column)
            ->select("{$column} as value")
            ->selectRaw('count(*) as aggregate'));
    }

    protected function label(string $value): string
    {
        return $this->labeler === null ? $value : ($this->labeler)($value);
    }
}
