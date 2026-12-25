<?php

namespace App\Services\Catalog\Filters;

use App\Services\Catalog\Format;
use Illuminate\Database\Query\Builder;

/**
 * A version's audio channel count (Mono, Stereo, 5.1, 7.1, "N channels"), most channels first.
 */
final class ChannelsFilter extends VersionOptionsFilter
{
    public function __construct()
    {
        parent::__construct('channels', 'Channels', 'audio_channels');
    }

    protected function constrainVersion(Builder $query, array $value): void
    {
        $query->whereIn('fv.audio_channels', array_map(intval(...), $value));
    }

    protected function accepts(string $value): bool
    {
        return ctype_digit($value) && (int) $value >= 1 && (int) $value <= 64 && (string) (int) $value === $value;
    }

    protected function label(string $value): string
    {
        return Format::channels((int) $value) ?? $value;
    }

    protected function sort(array $options): array
    {
        usort($options, fn (array $a, array $b): int => (int) $b['value'] <=> (int) $a['value']);

        return $options;
    }
}
