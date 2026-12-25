<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * The library an item is in (search results page only, where several libraries are in scope).
 */
final class LibraryFilter extends OptionsFilter
{
    /**
     * @param  array<int, string>  $labels  library id => label, for the libraries in scope
     */
    public function __construct(private readonly array $labels)
    {
        parent::__construct('library', 'Library');
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $items->whereIn('media_items.library_id', array_map(intval(...), $value));
    }

    protected function accepts(string $value): bool
    {
        return ctype_digit($value) && isset($this->labels[(int) $value]) && (string) (int) $value === $value;
    }

    protected function options(Builder $items, array $values): array
    {
        return $this->counted((clone $items)
            ->groupBy('media_items.library_id')
            ->select('media_items.library_id as value')
            ->selectRaw('count(*) as aggregate'));
    }

    protected function label(string $value): string
    {
        return $this->labels[(int) $value] ?? $value;
    }
}
