<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;

/**
 * Tracks in a lossless format (`lossless=1`): any version's audio codec is one of the lossless ones.
 *
 * @extends Filter<true>
 */
final class LosslessFilter extends Filter
{
    /**
     * Plex's codec names for lossless audio (WAV and AIFF report as PCM; DSD comes in several layouts).
     */
    public const array CODECS = ['flac', 'alac', 'pcm', 'wav', 'aiff', 'ape', 'wavpack', 'tta', 'dsd', 'dsd_lsbf', 'dsd_msbf', 'dsd_lsbf_planar', 'dsd_msbf_planar'];

    public function __construct()
    {
        parent::__construct('lossless', 'Lossless');
    }

    /**
     * @return true|null
     */
    public function parse(array $input): ?bool
    {
        $raw = $input[$this->key] ?? null;

        return $raw === '1' || $raw === 1 || $raw === true ? true : null;
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $items->whereIn('media_items.id', function (Builder $query): void {
            $query->select('fv.media_item_id')
                ->from('media_versions as fv')
                ->whereIn('fv.audio_codec', self::CODECS);
        });
    }

    /**
     * @return array{count: int}
     */
    public function facet(Builder $items, mixed $value, array $values): array
    {
        $query = clone $items;
        $this->apply($query, true, $values);

        return ['count' => $query->count()];
    }

    public function parameters(mixed $value): array
    {
        return [$this->key => '1'];
    }

    /**
     * @return array{key: string, label: string, kind: 'toggle', selected: bool}
     */
    public function definition(mixed $value): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'kind' => 'toggle', 'selected' => $value === true];
    }
}
