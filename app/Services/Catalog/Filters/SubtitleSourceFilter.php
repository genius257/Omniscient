<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * Whether subtitles are embedded in the file or an external sidecar file.
 */
final class SubtitleSourceFilter extends StreamOptionsFilter
{
    private const array SOURCES = ['embedded' => 'Embedded', 'external' => 'External'];

    public function __construct()
    {
        parent::__construct('subtitle_source', 'Subtitle source', self::SUBTITLE, 'is_external');
    }

    protected function accepts(string $value): bool
    {
        return isset(self::SOURCES[$value]);
    }

    protected function constrainStream(Builder $query, array $value): void
    {
        if (count($value) === 1) {
            $query->where('fs.is_external', $value[0] === 'external');
        }
    }

    protected function options(Builder $items, array $values): array
    {
        $options = [];

        foreach ($this->streams($items, $values)
            ->groupBy('fs.is_external')
            ->select('fs.is_external as value')
            ->selectRaw('count(distinct media_items.id) as aggregate')
            ->get() as $row) {
            /** @var object{value: bool|int|string|null, aggregate: int|string} $row */
            $value = in_array($row->value, [true, 1, '1', 't', 'true'], true) ? 'external' : 'embedded';
            $options[$value] = ['label' => self::SOURCES[$value], 'count' => (int) $row->aggregate];
        }

        return $options;
    }

    protected function label(string $value): string
    {
        return self::SOURCES[$value] ?? $value;
    }

    protected function sort(array $options): array
    {
        return self::inOrder($options, array_keys(self::SOURCES));
    }
}
