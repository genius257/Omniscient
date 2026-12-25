<?php

namespace App\Services\Catalog\Filters;

use App\Enums\MediaItemType;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Options from the item's tags of one kind (genres). Episodes have no genres of their own and are matched
 * by their show's.
 *
 * Filters use an uncorrelated `IN` subquery, which every database runs once. Facet counts compare
 * `lower(ft.kind)` so the (kind, value) index is not used: walking the scoped items first is much faster
 * than visiting every tag of that kind in all libraries (SQLite picks the index without statistics).
 */
final class TagFilter extends OptionsFilter
{
    public function __construct(string $key, string $label, private readonly string $kind, private readonly bool $viaShow = false)
    {
        parent::__construct($key, $label, searchable: true);
    }

    public function apply(Builder $items, mixed $value, array $values): void
    {
        if (! $this->viaShow) {
            $items->whereIn('media_items.id', function (Builder $query) use ($value): void {
                $query->select('ft.media_item_id')
                    ->from('media_item_tags as ft')
                    ->where('ft.kind', $this->kind)
                    ->whereIn('ft.value', $value);
            });

            return;
        }

        $items->whereIn(new Expression('(media_items.library_id, media_items.grandparent_rating_key)'), function (Builder $query) use ($value): void {
            $query->select(['fs.library_id', 'fs.rating_key'])
                ->from('media_item_tags as ft')
                ->join('media_items as fs', 'fs.id', '=', 'ft.media_item_id')
                ->where('fs.type', MediaItemType::Show->value)
                ->where('ft.kind', $this->kind)
                ->whereIn('ft.value', $value);
        });
    }

    protected function options(Builder $items, array $values): array
    {
        if (! $this->viaShow) {
            return $this->counted((clone $items)
                ->join('media_item_tags as ft', 'ft.media_item_id', '=', 'media_items.id')
                ->where(new Expression('lower(ft.kind)'), $this->kind)
                ->groupBy('ft.value')
                ->select('ft.value as value')
                ->selectRaw('count(distinct media_items.id) as aggregate'));
        }

        // Count episodes per show first, then add the counts up per show genre.
        $perShow = (clone $items)
            ->whereNotNull('media_items.grandparent_rating_key')
            ->groupBy('media_items.library_id', 'media_items.grandparent_rating_key')
            ->select(['media_items.library_id', 'media_items.grandparent_rating_key'])
            ->selectRaw('count(*) as episodes');

        return $this->counted(DB::query()
            ->fromSub($perShow, 'fe')
            ->join('media_items as fs', function (JoinClause $join): void {
                $join->on('fs.library_id', '=', 'fe.library_id')->on('fs.rating_key', '=', 'fe.grandparent_rating_key');
            })
            ->join('media_item_tags as ft', 'ft.media_item_id', '=', 'fs.id')
            ->where(new Expression('lower(ft.kind)'), $this->kind)
            ->groupBy('ft.value')
            ->select('ft.value as value')
            ->selectRaw('sum(fe.episodes) as aggregate'));
    }
}
