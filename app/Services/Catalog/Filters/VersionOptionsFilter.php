<?php

namespace App\Services\Catalog\Filters;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * Options from a column of the item's versions (Plex: Media), for example the video codec or container. An
 * item matches when any of its versions does.
 */
class VersionOptionsFilter extends OptionsFilter
{
    /**
     * @param  (Closure(string): string)|null  $labeler
     */
    public function __construct(string $key, string $label, protected readonly string $column, private readonly ?Closure $labeler = null)
    {
        parent::__construct($key, $label);
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $items->whereIn('media_items.id', function (Builder $query) use ($value): void {
            $query->select('fv.media_item_id')->from('media_versions as fv');

            $this->constrainVersion($query, $value);
        });
    }

    protected function options(Builder $items, array $values): array
    {
        return $this->counted((clone $items)
            ->join('media_versions as fv', 'fv.media_item_id', '=', 'media_items.id')
            ->groupBy("fv.{$this->column}")
            ->select("fv.{$this->column} as value")
            ->selectRaw('count(distinct media_items.id) as aggregate'));
    }

    /**
     * Narrow a query on `media_versions as fv` to the selected values.
     *
     * @param  list<string>  $value
     */
    protected function constrainVersion(Builder $query, array $value): void
    {
        $query->whereIn("fv.{$this->column}", $value);
    }

    protected function label(string $value): string
    {
        return $this->labeler === null ? $value : ($this->labeler)($value);
    }
}
