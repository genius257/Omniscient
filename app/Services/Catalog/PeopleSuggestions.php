<?php

namespace App\Services\Catalog;

use App\Enums\MediaItemType;
use Illuminate\Support\Facades\DB;

/**
 * People search for the person filters (actor, director, writer): the people of one kind whose name contains
 * the typed text, with how many items of the tab's type they are credited on.
 */
final class PeopleSuggestions
{
    public const int MIN_LENGTH = 2;

    public const int LIMIT = 8;

    /**
     * At most eight people, most items first, then by name.
     *
     * @param  list<int>  $libraryIds
     * @return list<array{name: string, count: int}>
     */
    public function find(array $libraryIds, MediaItemType $type, string $kind, string $text): array
    {
        if (mb_strlen($text) < self::MIN_LENGTH || $libraryIds === []) {
            return [];
        }

        $query = DB::table('media_item_people as p')
            ->join('media_items', 'media_items.id', '=', 'p.media_item_id')
            ->where('p.kind', $kind)
            ->whereIn('media_items.library_id', $libraryIds)
            ->where('media_items.type', $type->value);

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
