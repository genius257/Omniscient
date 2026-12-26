<?php

namespace App\Services\Catalog\Filters;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * Stream languages by ISO code, labelled with the language name the server gives (else the code), after two
 * pinned options of their own: `unknown`, a stream of this type without a language, and `none`, no stream of
 * this type at all. Plex leaves the language out of untagged streams (the sync stores null), and some files carry the
 * ISO code `und` (undetermined); both count as unknown.
 *
 * `none` cannot hold for the same stream as a partner filter: while the partner is active it matches nothing.
 */
final class LanguageFilter extends StreamOptionsFilter
{
    public const string NONE = 'none';

    public const string UNKNOWN = 'unknown';

    /**
     * Whether a stream's language is unknown (`fs` is the stream).
     */
    private const string UNKNOWN_CONDITION = "fs.language_code is null or fs.language_code in ('', 'und')";

    public function __construct(string $key, string $label, int $streamType)
    {
        parent::__construct($key, $label, $streamType, 'language_code');
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $languages = array_values(array_diff($value, [self::NONE]));
        $none = in_array(self::NONE, $value, true) && $this->partnerValue($values) === null;

        $items->where(function (Builder $query) use ($languages, $none, $values): void {
            // Without languages the stream condition matches nothing: `none` alone under an active partner.
            if ($languages !== [] || ! $none) {
                parent::apply($query, $languages, $values);
            }

            if ($none) {
                $this->withoutStreams($query, 'or');
            }
        });
    }

    protected function constrainStream(Builder $query, array $value): void
    {
        $codes = array_values(array_diff($value, [self::NONE, self::UNKNOWN]));
        $unknown = in_array(self::UNKNOWN, $value, true);

        if ($codes === [] && ! $unknown) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $query) use ($codes, $unknown): void {
            if ($codes !== []) {
                $query->whereIn('fs.language_code', $codes);
            }

            if ($unknown) {
                $query->orWhereRaw('('.self::UNKNOWN_CONDITION.')');
            }
        });
    }

    protected function options(Builder $items, array $values): array
    {
        $code = 'case when '.self::UNKNOWN_CONDITION." then '' else fs.language_code end";
        $options = [];

        // Grouped by the output alias: MariaDB's ONLY_FULL_GROUP_BY does not match a repeated CASE expression,
        // and the alias is a name no joined table has, so PostgreSQL cannot read it as an input column.
        foreach ($this->streams($items, $values)
            ->select(new Expression("{$code} as language_key"))
            ->selectRaw('max(fs.language) as name')
            ->selectRaw('count(distinct media_items.id) as aggregate')
            ->groupBy('language_key')
            ->get() as $row) {
            /** @var object{language_key: string, name: string|null, aggregate: int|string} $row */
            if ($row->language_key === '') {
                $options[self::UNKNOWN] = ['label' => $this->label(self::UNKNOWN), 'count' => (int) $row->aggregate];
            } elseif ($row->language_key !== self::NONE && $row->language_key !== self::UNKNOWN) {
                $options[$row->language_key] = ['label' => $row->name !== null && $row->name !== '' ? $row->name : $row->language_key, 'count' => (int) $row->aggregate];
            }
        }

        $withoutStreams = clone $items;
        $this->withoutStreams($withoutStreams);
        $options[self::NONE] = ['label' => $this->label(self::NONE), 'count' => $this->partnerValue($values) === null ? $withoutStreams->count() : 0];

        return $options;
    }

    protected function label(string $value): string
    {
        return match ($value) {
            self::NONE => $this->streamType === self::AUDIO ? 'No audio' : 'No subtitles',
            self::UNKNOWN => 'Unknown language',
            default => $value,
        };
    }

    protected function pinned(string $value): bool
    {
        return $value === self::UNKNOWN || $value === self::NONE;
    }

    /**
     * The unknown language and none first (pinned, so the 200-option cap never drops them), then languages by
     * count.
     */
    protected function sort(array $options): array
    {
        $special = [self::UNKNOWN, self::NONE];
        $languages = parent::sort(array_values(array_filter($options, fn (array $option): bool => ! in_array($option['value'], $special, true))));

        return [...self::inOrder(array_values(array_filter($options, fn (array $option): bool => in_array($option['value'], $special, true))), $special), ...$languages];
    }

    /**
     * Narrow a query on `media_items` to items without a stream of this type. Like the facet counts it compares
     * `fs.stream_type + 0`, so each item's own versions and streams are read (SQLite would otherwise walk every
     * stream of the type for every item).
     */
    private function withoutStreams(Builder $query, string $boolean = 'and'): void
    {
        $query->whereNotExists(function (Builder $streams): void {
            $streams->selectRaw('1')
                ->from('media_versions as fv')
                ->join('media_streams as fs', 'fs.media_version_id', '=', 'fv.id')
                ->whereColumn('fv.media_item_id', 'media_items.id')
                ->where(new Expression('fs.stream_type + 0'), $this->streamType);
        }, $boolean);
    }
}
