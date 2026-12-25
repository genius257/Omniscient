<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * Items with every picked person of one kind (actor, director or writer) in their own cast and crew
 * (`actor[]=Name`, the exact stored name). Unlike option filters, each added person narrows the results.
 * People are picked from item pages or the people search, so there is no option list and no facet.
 *
 * Each person is its own uncorrelated `IN` subquery on (kind, name), which uses that index and runs once.
 *
 * @extends Filter<list<string>>
 */
final class PeopleFilter extends Filter
{
    public function __construct(string $key, string $label, private readonly string $kind)
    {
        parent::__construct($key, $label);
    }

    /**
     * @return list<string>|null
     */
    public function parse(array $input): ?array
    {
        return self::strings($input, $this->key, OptionsFilter::MAX_SELECTED);
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        foreach ($value as $name) {
            $items->whereIn('media_items.id', function (Builder $query) use ($name): void {
                $query->select('fp.media_item_id')
                    ->from('media_item_people as fp')
                    ->where('fp.kind', $this->kind)
                    ->where('fp.name', $name);
            });
        }
    }

    public function facet(Builder $items, mixed $value, array $values): ?array
    {
        return null;
    }

    public function parameters(mixed $value): array
    {
        return [$this->key => $value];
    }

    /**
     * @return array{key: string, label: string, kind: 'people', selected: list<string>}
     */
    public function definition(mixed $value): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'kind' => 'people', 'selected' => $value ?? []];
    }
}
