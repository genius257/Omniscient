<?php

namespace App\Services\Catalog;

use App\Enums\MediaItemType;
use App\Services\Catalog\Filters\Filter;
use Illuminate\Database\Query\Builder;

/**
 * What a catalog URL asks for: the validated filter selections, sort, order, view mode and page. Unknown
 * keys and invalid values are dropped, never rejected.
 */
final class CatalogState
{
    /**
     * @param  list<Filter<mixed>>  $filters
     * @param  array<string, mixed>  $values  active filters' selections, keyed by filter key
     * @param  'asc'|'desc'  $order
     * @param  'grid'|'table'  $mode
     */
    private function __construct(
        public readonly MediaItemType $type,
        public readonly array $filters,
        public readonly array $values,
        public readonly string $sort,
        public readonly string $order,
        public readonly string $mode,
        public readonly int $page,
    ) {}

    /**
     * @param  list<Filter<mixed>>  $filters
     * @param  array<array-key, mixed>  $input  the URL query
     */
    public static function fromInput(MediaItemType $type, array $filters, array $input): self
    {
        $values = [];

        foreach ($filters as $filter) {
            $value = $filter->parse($input);

            if ($value !== null) {
                $values[$filter->key] = $value;
            }
        }

        $sort = $input['sort'] ?? null;
        $order = $input['order'] ?? null;
        $mode = $input['mode'] ?? null;
        $page = $input['page'] ?? null;

        return new self(
            $type,
            $filters,
            $values,
            is_string($sort) && in_array($sort, Sorts::valuesFor($type), true) ? $sort : Sorts::DEFAULT,
            $order === 'desc' ? 'desc' : 'asc',
            $mode === 'table' ? 'table' : 'grid',
            is_string($page) && ctype_digit($page) && (int) $page >= 1 && strlen($page) <= 9 ? (int) $page : 1,
        );
    }

    /**
     * Narrow the item query by every active filter, optionally all but one (for that filter's facet).
     */
    public function applyTo(Builder $items, ?string $except = null): void
    {
        $values = $this->valuesExcept($except);

        foreach ($this->filters as $filter) {
            if (array_key_exists($filter->key, $values)) {
                $filter->apply($items, $values[$filter->key], $values);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function valuesExcept(?string $key): array
    {
        $values = $this->values;

        if ($key !== null) {
            unset($values[$key]);
        }

        return $values;
    }

    public function activeFilterCount(): int
    {
        return count($this->values);
    }

    public function sortsByTitle(): bool
    {
        return $this->sort === 'title';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        return array_map(fn (Filter $filter): array => $filter->definition($this->values[$filter->key] ?? null), $this->filters);
    }

    /**
     * The canonical query string of the filters, sort/order (when not the default) and mode (when not the
     * grid), without the page: keys in a fixed order, list values sorted. Saved views store it and the
     * frontend compares it to tell whether a view was edited.
     */
    public function canonicalQuery(): string
    {
        $parameters = [];

        foreach ($this->filters as $filter) {
            if (array_key_exists($filter->key, $this->values)) {
                $parameters = [...$parameters, ...$filter->parameters($this->values[$filter->key])];
            }
        }

        if ($this->sort !== Sorts::DEFAULT) {
            $parameters['sort'] = $this->sort;
        }

        if ($this->order !== 'asc') {
            $parameters['order'] = $this->order;
        }

        if ($this->mode !== 'grid') {
            $parameters['mode'] = $this->mode;
        }

        return self::queryString($parameters);
    }

    /**
     * Render parameters as `name=value` and `name[]=value` pairs, in the given order.
     *
     * @param  array<string, string|list<string>>  $parameters
     */
    public static function queryString(array $parameters): string
    {
        $pairs = [];

        foreach ($parameters as $name => $value) {
            foreach (is_array($value) ? $value : [$value] as $single) {
                $pairs[] = rawurlencode($name).(is_array($value) ? '[]' : '').'='.rawurlencode($single);
            }
        }

        return implode('&', $pairs);
    }
}
