<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * One catalog filter (SPEC Q38): how it reads its URL parameters, narrows the item query, computes its facet
 * values and describes itself to the filter panel. Item queries are on the unaliased `media_items` table, so
 * correlated subqueries refer to `media_items.id`; each filter aliases its own subquery tables.
 *
 * @template TValue
 */
abstract class Filter
{
    public function __construct(public readonly string $key, public readonly string $label) {}

    /**
     * The validated selection from the URL query, or null when the filter is not active (absent or invalid).
     *
     * @param  array<array-key, mixed>  $input
     * @return TValue|null
     */
    abstract public function parse(array $input): mixed;

    /**
     * Narrow the item query to the selection.
     *
     * @param  TValue  $value
     * @param  array<string, mixed>  $values  every active filter's selection, keyed by filter key
     */
    abstract public function apply(Builder $items, mixed $value, array $values): void;

    /**
     * The facet values for the panel: computed on the items matching every other active filter.
     *
     * @param  TValue|null  $value
     * @param  array<string, mixed>  $values  the other active filters' selections
     * @return array<string, mixed>|null null when the filter has no facet values
     */
    abstract public function facet(Builder $items, mixed $value, array $values): ?array;

    /**
     * The URL parameters of a selection, in a fixed order: name => value (list values for `key[]`).
     *
     * @param  TValue  $value
     * @return array<string, string|list<string>>
     */
    abstract public function parameters(mixed $value): array;

    /**
     * The panel's definition of this filter with its current selection.
     *
     * @param  TValue|null  $value
     * @return array<string, mixed>
     */
    abstract public function definition(mixed $value): array;

    /**
     * A non-negative number from the input, or null.
     *
     * @param  array<array-key, mixed>  $input
     */
    protected static function number(array $input, string $name): ?float
    {
        $raw = $input[$name] ?? null;

        if (! is_string($raw) && ! is_int($raw) && ! is_float($raw)) {
            return null;
        }

        $raw = trim((string) $raw);

        if ($raw === '' || ! is_numeric($raw)) {
            return null;
        }

        $number = (float) $raw;

        return is_finite($number) && $number >= 0 && $number < 1e12 ? $number : null;
    }

    /**
     * A number as a URL value without a trailing ".0".
     */
    protected static function numberParameter(float $number): string
    {
        return rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');
    }
}
