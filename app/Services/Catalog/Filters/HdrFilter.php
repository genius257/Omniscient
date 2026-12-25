<?php

namespace App\Services\Catalog\Filters;

use App\Services\Catalog\Format;
use Illuminate\Database\Query\Builder;

/**
 * A version's HDR kind; `sdr` matches versions without HDR.
 */
final class HdrFilter extends VersionOptionsFilter
{
    public function __construct()
    {
        parent::__construct('hdr', 'HDR', 'hdr');
    }

    protected function accepts(string $value): bool
    {
        return isset(Format::HDR[$value]);
    }

    protected function constrainVersion(Builder $query, array $value): void
    {
        $kinds = array_values(array_diff($value, ['sdr']));

        $query->where(function (Builder $query) use ($kinds, $value): void {
            if ($kinds !== []) {
                $query->whereIn('fv.hdr', $kinds);
            }

            if (in_array('sdr', $value, true)) {
                $query->orWhereNull('fv.hdr');
            }
        });
    }

    protected function options(Builder $items, array $values): array
    {
        $options = [];

        foreach ((clone $items)
            ->join('media_versions as fv', 'fv.media_item_id', '=', 'media_items.id')
            ->groupBy('fv.hdr')
            ->select('fv.hdr as value')
            ->selectRaw('count(distinct media_items.id) as aggregate')
            ->get() as $row) {
            /** @var object{value: string|null, aggregate: int|string} $row */
            $value = $row->value ?? 'sdr';

            if (isset(Format::HDR[$value])) {
                $options[$value] = ['label' => Format::HDR[$value], 'count' => (int) $row->aggregate];
            }
        }

        return $options;
    }

    protected function label(string $value): string
    {
        return Format::HDR[$value] ?? $value;
    }

    protected function sort(array $options): array
    {
        return self::inOrder($options, array_keys(Format::HDR));
    }
}
