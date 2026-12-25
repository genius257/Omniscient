<?php

namespace App\Services\Catalog;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Support\MediaCard;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Search palette suggestions: the best few title matches per kind with each kind's total, from one query
 * (window functions rank and count within each kind).
 */
final class SearchSuggestions
{
    /**
     * The kinds search covers, in group order.
     *
     * @var list<MediaItemType>
     */
    public const array TYPES = [MediaItemType::Movie, MediaItemType::Show, MediaItemType::Episode, MediaItemType::Artist, MediaItemType::Album, MediaItemType::Track];

    public const int MIN_LENGTH = 2;

    /**
     * The columns a card needs.
     */
    private const array CARD_COLUMNS = ['id', 'library_id', 'type', 'title', 'title_sort', 'original_title', 'parent_title', 'grandparent_title', 'year', 'index', 'parent_index', 'leaf_count', 'child_count', 'thumb'];

    /**
     * @param  list<int>  $libraryIds  the libraries visible to the viewer
     * @return list<array{type: string, label: string, total: int, href: string, items: list<array<string, mixed>>}>
     */
    public function groups(array $libraryIds, string $text): array
    {
        if (mb_strlen($text) < self::MIN_LENGTH || $libraryIds === []) {
            return [];
        }

        $ranked = self::matches(DB::table('media_items'), $libraryIds, $text);
        $title = 'media_items.title';
        $rank = 'case when '.TextMatch::sql($ranked, $title).' then 0 when '.TextMatch::sql($ranked, $title).' then 1 when '.TextMatch::sql($ranked, $title).' then 2 else 3 end';

        $ranked->select(array_map(fn (string $column): string => "media_items.{$column}", self::CARD_COLUMNS))
            ->addSelect(new Expression('row_number() over (partition by media_items.type order by '.$rank.', '.Sorts::TITLE_KEY.', media_items.id) as suggestion_position'))
            ->addBinding([TextMatch::exactly($text), TextMatch::startsWith($text), TextMatch::contains($text)], 'select')
            ->addSelect(new Expression('count(*) over (partition by media_items.type) as suggestion_total'));

        $items = MediaItem::query()
            ->fromSub($ranked, 'media_items')
            ->whereRaw(new Expression("suggestion_position <= case when type in ('episode', 'track') then 3 else 5 end"))
            ->orderBy('suggestion_position')
            ->get()
            ->groupBy(fn (MediaItem $item): string => $item->type->value);

        $groups = [];

        foreach (self::TYPES as $type) {
            $matches = $items->get($type->value);

            if ($matches === null || $matches->isEmpty()) {
                continue;
            }

            $groups[] = [
                'type' => $type->value,
                'label' => $type->pluralLabel(),
                'total' => (int) $matches->first()->getAttribute('suggestion_total'),
                'href' => route('search', ['q' => $text, 'tab' => $type->tabSlug()], false),
                'items' => array_values($matches->map(fn (MediaItem $item): array => MediaCard::from($item))->all()),
            ];
        }

        return $groups;
    }

    /**
     * Matches per kind for the search page's tabs, in one grouped query.
     *
     * @param  list<int>  $libraryIds
     * @return array<string, int> item type => count
     */
    public function counts(array $libraryIds, string $text): array
    {
        if ($text === '' || $libraryIds === []) {
            return [];
        }

        $counts = [];

        foreach (self::matches(DB::table('media_items'), $libraryIds, $text)
            ->groupBy('media_items.type')
            ->select('media_items.type')
            ->selectRaw('count(*) as aggregate')
            ->get() as $row) {
            /** @var object{type: string, aggregate: int|string} $row */
            $counts[$row->type] = (int) $row->aggregate;
        }

        return $counts;
    }

    /**
     * Items of the searched kinds in the libraries whose title (or, for tracks, track artist) contains the
     * text, case-insensitively.
     *
     * A substring match reads every row anyway, so the library condition is written as `+library_id`: a plain
     * column lets SQLite walk the (library_id, type, ...) indexes and look up each row, about twice as slow as
     * scanning the table. Unary plus is a no-op on every database.
     *
     * @param  list<int>  $libraryIds
     */
    private static function matches(Builder $query, array $libraryIds, string $text): Builder
    {
        $pattern = TextMatch::contains($text);

        return $query
            ->whereIn(new Expression('+media_items.library_id'), $libraryIds)
            ->whereIn('media_items.type', array_map(fn (MediaItemType $type): string => $type->value, self::TYPES))
            ->where(function (Builder $query) use ($pattern): void {
                TextMatch::where($query, 'media_items.title', $pattern)
                    ->orWhere(function (Builder $query) use ($pattern): void {
                        TextMatch::where($query->where('media_items.type', MediaItemType::Track->value), 'media_items.original_title', $pattern);
                    });
            });
    }
}
