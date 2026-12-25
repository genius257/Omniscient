<?php

namespace App\Services\Catalog\Filters;

use App\Services\Catalog\Format;
use Illuminate\Database\Query\Builder;

/**
 * A version's video resolution, with fixed labels (4K, 1080p, ... SD) in a fixed order.
 */
final class ResolutionFilter extends VersionOptionsFilter
{
    public function __construct()
    {
        parent::__construct('resolution', 'Resolution', 'video_resolution');
    }

    protected function accepts(string $value): bool
    {
        return isset(Format::RESOLUTIONS[$value]);
    }

    protected function options(Builder $items, array $values): array
    {
        return array_filter(parent::options($items, $values), fn (string|int $value): bool => isset(Format::RESOLUTIONS[(string) $value]), ARRAY_FILTER_USE_KEY);
    }

    protected function label(string $value): string
    {
        return Format::RESOLUTIONS[$value] ?? $value;
    }

    protected function sort(array $options): array
    {
        return self::inOrder($options, Format::resolutionValues());
    }
}
