<?php

namespace App\Services\Catalog\Filters;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * Options from the streams of one type (audio, subtitles) of the item's versions, for example the audio
 * codec or the subtitle language. An item matches when any such stream does. Two filters can share a
 * stream: then both must hold for the same stream (subtitle language + subtitle source).
 *
 * Filters use an uncorrelated `IN` subquery (the (stream_type, language_code) index serves language
 * filters). Facet counts compare `fs.stream_type + 0` so that index is not used there: walking the scoped
 * items and their versions first is much faster than visiting every stream of that type in all libraries
 * (SQLite picks the index without statistics).
 */
class StreamOptionsFilter extends OptionsFilter
{
    public const int AUDIO = 2;

    public const int SUBTITLE = 3;

    private ?StreamOptionsFilter $partner = null;

    private bool $leads = true;

    /**
     * @param  (Closure(string): string)|null  $labeler
     */
    public function __construct(string $key, string $label, protected readonly int $streamType, protected readonly string $column, private readonly ?Closure $labeler = null)
    {
        parent::__construct($key, $label);
    }

    /**
     * Make both filters match on the same stream. This filter applies the combined condition when both are
     * active.
     */
    public function shareStreamWith(self $partner): void
    {
        $this->partner = $partner;
        $partner->partner = $this;
        $partner->leads = false;
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        $partnerValue = $this->partnerValue($values);

        if (! $this->leads && $partnerValue !== null) {
            return;
        }

        $items->whereIn('media_items.id', function (Builder $query) use ($value, $partnerValue): void {
            $query->select('fv.media_item_id')
                ->from('media_streams as fs')
                ->join('media_versions as fv', 'fv.id', '=', 'fs.media_version_id')
                ->where('fs.stream_type', $this->streamType);

            $this->constrainStream($query, $value);

            if ($partnerValue !== null) {
                $this->partner?->constrainStream($query, $partnerValue);
            }
        });
    }

    protected function options(Builder $items, array $values): array
    {
        $query = $this->streams($items, $values)
            ->groupBy("fs.{$this->column}")
            ->select("fs.{$this->column} as value")
            ->selectRaw('count(distinct media_items.id) as aggregate');

        return $this->counted($query);
    }

    /**
     * The given items joined with their streams of this filter's type, narrowed by an active partner filter.
     *
     * @param  array<string, mixed>  $values
     */
    protected function streams(Builder $items, array $values): Builder
    {
        $query = (clone $items)
            ->join('media_versions as fv', 'fv.media_item_id', '=', 'media_items.id')
            ->join('media_streams as fs', 'fs.media_version_id', '=', 'fv.id')
            ->where(new Expression('fs.stream_type + 0'), $this->streamType);

        $partnerValue = $this->partnerValue($values);

        if ($partnerValue !== null) {
            $this->partner?->constrainStream($query, $partnerValue);
        }

        return $query;
    }

    /**
     * Narrow a query on `media_streams as fs` to the selected values.
     *
     * @param  list<string>  $value
     */
    protected function constrainStream(Builder $query, array $value): void
    {
        $query->whereIn("fs.{$this->column}", $value);
    }

    protected function label(string $value): string
    {
        return $this->labeler === null ? $value : ($this->labeler)($value);
    }

    /**
     * The selection of the partner filter, when it is active.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>|null
     */
    protected function partnerValue(array $values): ?array
    {
        if ($this->partner === null) {
            return null;
        }

        /** @var list<string>|null $value */
        $value = $values[$this->partner->key] ?? null;

        return $value;
    }
}
