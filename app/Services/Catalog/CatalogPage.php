<?php

namespace App\Services\Catalog;

use App\Models\MediaItem;
use App\Models\MediaVersion;
use App\Support\MediaCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Expression;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;

/**
 * The list part of a library tab or search results page: items (infinite scroll), totals, sort, table
 * columns, filters with their deferred facet values and the A-Z jump list. Every prop is a closure, so a
 * partial reload (the next page, the facets) computes only what it asks for.
 */
final class CatalogPage
{
    public const int PER_PAGE = 60;

    private const array COLUMNS = [
        'media_items.id', 'media_items.library_id', 'media_items.type', 'media_items.title', 'media_items.title_sort',
        'media_items.original_title', 'media_items.parent_title', 'media_items.grandparent_title', 'media_items.year',
        'media_items.index', 'media_items.parent_index', 'media_items.content_rating',
        'media_items.originally_available_at', 'media_items.duration', 'media_items.leaf_count',
        'media_items.child_count', 'media_items.thumb', 'media_items.plex_added_at',
    ];

    private ?int $total = null;

    /**
     * @var list<array{initial: string, count: int}>|null
     */
    private ?array $initials = null;

    /**
     * @param  array<array-key, mixed>  $urlQuery  the request's query, kept on the paginator's links
     */
    public function __construct(
        private readonly CatalogScope $scope,
        private readonly CatalogState $state,
        private readonly string $timezone,
        private readonly string $path,
        private readonly array $urlQuery = [],
        private ?int $tabTotal = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function props(): array
    {
        return [
            'items' => Inertia::scroll(fn (): LengthAwarePaginator => $this->items()),
            'total' => fn (): int => $this->total(),
            'tabTotal' => fn (): int => $this->tabTotal(),
            'sort' => $this->state->sort,
            'order' => $this->state->order,
            'sorts' => Sorts::optionsFor($this->scope->type),
            'mode' => $this->state->mode,
            'columns' => Table::columns($this->scope->type),
            'filters' => $this->state->definitions(),
            'activeFilterCount' => $this->state->activeFilterCount(),
            'facets' => Inertia::defer(fn (): array => $this->facets()),
            'letters' => fn (): ?array => $this->letters(),
            'query' => $this->state->canonicalQuery(),
        ];
    }

    /**
     * Items matching the filters. When filters or a text match make counting expensive and the list is sorted
     * by title, the count comes from the jump list's grouped query, which the page needs anyway.
     */
    public function total(): int
    {
        if ($this->total !== null) {
            return $this->total;
        }

        if ($this->state->sortsByTitle() && ($this->state->activeFilterCount() > 0 || $this->scope->text !== null)) {
            return $this->total = array_sum(array_column($this->initials(), 'count'));
        }

        return $this->total = $this->filtered()->count();
    }

    /**
     * All items of the tab, ignoring the filters.
     */
    public function tabTotal(): int
    {
        if ($this->state->activeFilterCount() === 0) {
            return $this->total();
        }

        return $this->tabTotal ??= $this->scope->query()->count();
    }

    /**
     * The current page of items as cards with their initial and table cells.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function items(): LengthAwarePaginator
    {
        $total = $this->total();
        $page = $this->state->page;
        /** @var list<array<string, mixed>> $data */
        $data = [];

        if (($page - 1) * self::PER_PAGE < $total) {
            $query = $this->filtered()->select(self::COLUMNS);
            Sorts::apply($query->getQuery(), $this->scope->type, $this->state->sort, $this->state->order);
            $items = $query->forPage($page, self::PER_PAGE)->get();
            $versions = $this->versions($items);

            foreach ($items as $item) {
                $data[] = [
                    ...MediaCard::from($item),
                    'letter' => self::letterOf($item->title_sort ?? $item->title),
                    'cells' => Table::cells($item, $versions[$item->id] ?? [], $this->timezone),
                ];
            }
        }

        return new LengthAwarePaginator($data, $total, self::PER_PAGE, $page, [
            'path' => $this->path,
            'pageName' => 'page',
            'query' => array_diff_key($this->urlQuery, ['page' => true]),
        ]);
    }

    /**
     * Facet values per filter key, each computed on the items matching every other active filter.
     *
     * @return array<string, array<string, mixed>>
     */
    public function facets(): array
    {
        $facets = [];

        foreach ($this->state->filters as $filter) {
            $items = $this->scope->query()->toBase();
            $this->state->applyTo($items, except: $filter->key);
            $facet = $filter->facet($items, $this->state->values[$filter->key] ?? null, $this->state->valuesExcept($filter->key));

            if ($facet !== null) {
                $facets[$filter->key] = $facet;
            }
        }

        return $facets;
    }

    /**
     * For `#` and A-Z, the page on which the first item with that initial appears in the current order (null
     * when none does); null unless sorted by title. One grouped query: the groups come back in sort order
     * (ordered by their first or last sort key under the database's own collation), so running counts give
     * the number of items before each group.
     *
     * @return list<array{letter: string, page: int|null}>|null
     */
    public function letters(): ?array
    {
        if (! $this->state->sortsByTitle()) {
            return null;
        }

        $pages = [];
        $before = 0;

        foreach ($this->initials() as $group) {
            $pages[self::letterOf($group['initial'])] ??= intdiv($before, self::PER_PAGE) + 1;
            $before += $group['count'];
        }

        return array_map(fn (string $letter): array => ['letter' => $letter, 'page' => $pages[$letter] ?? null], ['#', ...range('A', 'Z')]);
    }

    /**
     * The jump-list letter of a sort title: A-Z by its first character, `#` for anything else.
     */
    public static function letterOf(string $sortTitle): string
    {
        $first = strtoupper(substr($sortTitle, 0, 1));

        // Byte comparison: ctype_upper() follows the C locale and can accept bytes of multibyte characters.
        return $first >= 'A' && $first <= 'Z' ? $first : '#';
    }

    /**
     * The number of matching items per initial of the sort title, in the current title order.
     *
     * @return list<array{initial: string, count: int}>
     */
    private function initials(): array
    {
        if ($this->initials !== null) {
            return $this->initials;
        }

        $this->initials = [];

        foreach ($this->filtered()->toBase()
            ->select(new Expression(Sorts::INITIAL.' as initial'))
            ->selectRaw('count(*) as aggregate')
            ->groupBy(new Expression(Sorts::INITIAL))
            ->orderBy(new Expression($this->state->order === 'desc' ? 'max('.Sorts::TITLE_KEY.')' : 'min('.Sorts::TITLE_KEY.')'), $this->state->order)
            ->get() as $row) {
            /** @var object{initial: string|null, aggregate: int|string} $row */
            $this->initials[] = ['initial' => (string) $row->initial, 'count' => (int) $row->aggregate];
        }

        return $this->initials;
    }

    /**
     * @return Builder<MediaItem>
     */
    private function filtered(): Builder
    {
        $query = $this->scope->query();
        $this->state->applyTo($query->getQuery());

        return $query;
    }

    /**
     * The versions of the listed items that have files, with each version's summed part size, in one query.
     *
     * @param  Collection<int, MediaItem>  $items
     * @return array<int, list<MediaVersion>>
     */
    private function versions(Collection $items): array
    {
        if ($items->isEmpty() || ! $this->scope->type->hasFiles()) {
            return [];
        }

        $versions = [];

        foreach (MediaVersion::query()
            ->whereIn('media_item_id', $items->modelKeys())
            ->select(['id', 'media_item_id', 'video_resolution', 'hdr', 'video_codec', 'audio_codec', 'audio_channels', 'bitrate'])
            ->withSum('parts as total_size', 'size')
            ->orderBy('id')
            ->get() as $version) {
            $versions[$version->media_item_id][] = $version;
        }

        return $versions;
    }
}
