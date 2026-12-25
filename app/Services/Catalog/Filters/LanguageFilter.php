<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * Stream languages by ISO code, labelled with the language name the server gives (else the code).
 */
final class LanguageFilter extends StreamOptionsFilter
{
    public function __construct(string $key, string $label, int $streamType)
    {
        parent::__construct($key, $label, $streamType, 'language_code');
    }

    protected function options(Builder $items, array $values): array
    {
        $options = [];

        foreach ($this->streams($items, $values)
            ->whereNotNull('fs.language_code')
            ->groupBy('fs.language_code')
            ->select('fs.language_code as value')
            ->selectRaw('max(fs.language) as name')
            ->selectRaw('count(distinct media_items.id) as aggregate')
            ->get() as $row) {
            /** @var object{value: string, name: string|null, aggregate: int|string} $row */
            if ($row->value === '') {
                continue;
            }

            $options[$row->value] = ['label' => $row->name !== null && $row->name !== '' ? $row->name : $row->value, 'count' => (int) $row->aggregate];
        }

        return $options;
    }
}
