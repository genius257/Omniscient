<?php

namespace App\Services\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * People search for the person filters (actor, director, writer): the people of one kind whose name contains
 * the typed text, with how many of the listed items they are credited on, so picking one lists exactly that
 * many items.
 */
final class PeopleSuggestions
{
    public const int MIN_LENGTH = 2;

    public const int LIMIT = 8;

    /**
     * At most eight people, most items first, then by name.
     *
     * @param  Builder  $items  the items the page lists: its scope with every active filter applied
     * @param  list<string>  $picked  the people of this kind already picked, left out
     * @return list<array{name: string, count: int}>
     */
    public function find(Builder $items, string $kind, string $text, array $picked = []): array
    {
        if (mb_strlen($text) < self::MIN_LENGTH) {
            return [];
        }

        $query = DB::table('media_item_people as p')
            ->where('p.kind', $kind)
            ->whereIn('p.media_item_id', $items->select('media_items.id'))
            ->whereNotIn('p.name', $picked);

        TextMatch::where($query, 'p.name', TextMatch::contains($text));

        $people = [];

        foreach ($query
            ->groupBy('p.name')
            ->select('p.name')
            ->selectRaw('count(distinct p.media_item_id) as aggregate')
            ->orderByDesc('aggregate')
            ->orderBy('p.name')
            ->limit(self::LIMIT)
            ->get() as $row) {
            /** @var object{name: string, aggregate: int|string} $row */
            $people[] = ['name' => $row->name, 'count' => (int) $row->aggregate];
        }

        return $people;
    }
}
