<?php

namespace App\Services\ItemPage;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The props of the item page (`items/show`, contract `ItemPageProps` in task 013): loads the item with its
 * relatives in a fixed number of queries and hands each section to its presenter.
 *
 * @phpstan-import-type HeroItem from HeroPresenter
 * @phpstan-import-type VersionRow from VersionsPresenter
 * @phpstan-import-type Children from ChildrenPresenter
 * @phpstan-import-type People from PeoplePresenter
 * @phpstan-import-type Copy from AvailableOnPresenter
 * @phpstan-import-type Folder from FoldersPresenter
 * @phpstan-import-type FactCard from TrackCardsPresenter
 *
 * @phpstan-type Props array{item: HeroItem, library: array{id: int, title: string, href: string}, breadcrumbs: list<array{title: string, href: string}>, availableOn: list<Copy>, cards: list<FactCard>, versions: list<VersionRow>, children: Children|null, people: People, folders: list<Folder>|null, canSeeFiles: bool}
 */
final class ItemPage
{
    public function __construct(
        private readonly HeroPresenter $hero,
        private readonly VersionsPresenter $versions,
        private readonly ChildrenPresenter $children,
        private readonly PeoplePresenter $people,
        private readonly AvailableOnPresenter $availableOn,
        private readonly FoldersPresenter $folders,
        private readonly TrackCardsPresenter $cards,
    ) {}

    /**
     * @return Props
     */
    public function props(MediaItem $item, ?User $viewer): array
    {
        $family = $this->family($item);
        $library = $item->library;
        $canSeeFiles = $viewer?->isAdmin() ?? false;

        return [
            'item' => $this->hero->present($family),
            'library' => [
                'id' => $library->id,
                'title' => $library->title,
                'href' => route('libraries.show', $library, false),
            ],
            'breadcrumbs' => $this->breadcrumbs($family),
            'availableOn' => $this->availableOn->present($item, $viewer),
            'cards' => $this->cards->present($family),
            'versions' => $item->type->hasFiles() ? $this->versions->present($item, $canSeeFiles) : [],
            'children' => $this->children->present($family),
            'people' => $this->people->present($item),
            'folders' => $this->folders->present($item, $canSeeFiles),
            'canSeeFiles' => $canSeeFiles,
        ];
    }

    /**
     * The item with what its page needs eager loaded, its show/season or artist/album, and its children.
     */
    private function family(MediaItem $item): ItemFamily
    {
        $byId = fn (Builder|Relation $query) => $query->orderBy('id');

        $item->loadMissing('library');
        $item->load([
            'externalIds',
            'tags' => $byId,
            'people',
            ...$item->type->hasFiles() ? ['versions' => $byId, 'versions.parts' => $byId, 'versions.streams' => $byId] : [],
        ]);

        $ancestors = $this->ancestors($item);
        $parent = $ancestors->get($item->parent_rating_key ?? '');
        $grandparent = $ancestors->get($item->grandparent_rating_key ?? '');

        return new ItemFamily(
            item: $item,
            show: match ($item->type) {
                MediaItemType::Season => $parent,
                MediaItemType::Episode => $grandparent,
                default => null,
            },
            season: $item->type === MediaItemType::Episode ? $parent : null,
            artist: match ($item->type) {
                MediaItemType::Album => $parent,
                MediaItemType::Track => $grandparent,
                default => null,
            },
            album: $item->type === MediaItemType::Track ? $parent : null,
            children: $this->childrenOf($item),
        );
    }

    /**
     * The item's parent and grandparent in its library, by rating key, with their external IDs (TMDB links of
     * seasons and episodes use the show's) and, for tracks, their tags (the track page shows the album's).
     *
     * @return Collection<array-key, MediaItem>
     */
    private function ancestors(MediaItem $item): Collection
    {
        $keys = array_values(array_filter([$item->parent_rating_key, $item->grandparent_rating_key], fn (?string $key): bool => $key !== null));

        if ($keys === [] || in_array($item->type, [MediaItemType::Movie, MediaItemType::Show, MediaItemType::Artist], true)) {
            return new Collection;
        }

        return MediaItem::query()
            ->where('library_id', $item->library_id)
            ->whereIn('rating_key', $keys)
            ->with(['externalIds', ...$item->type === MediaItemType::Track ? ['tags' => fn (Relation $tags) => $tags->orderBy('id')] : []])
            ->get()
            ->keyBy('rating_key');
    }

    /**
     * A show's seasons and a season's episodes by number, an artist's albums by year then title, an album's
     * tracks by disc and number (unknown numbers and years last). Episodes and tracks come with their versions,
     * tracks also with their streams (the album page shows bit depths and sample rates).
     *
     * @return Collection<int, MediaItem>
     */
    private function childrenOf(MediaItem $item): Collection
    {
        $type = match ($item->type) {
            MediaItemType::Show => MediaItemType::Season,
            MediaItemType::Season => MediaItemType::Episode,
            MediaItemType::Artist => MediaItemType::Album,
            MediaItemType::Album => MediaItemType::Track,
            default => null,
        };

        if ($type === null) {
            return new Collection;
        }

        $children = MediaItem::query()
            ->where('library_id', $item->library_id)
            ->where('parent_rating_key', $item->rating_key)
            ->where('type', $type)
            ->when($type->hasFiles(), fn (Builder $query) => $query->with([
                'versions' => fn (Relation $versions) => $versions->orderBy('id'),
                ...$type === MediaItemType::Track ? ['versions.streams' => fn (Relation $streams) => $streams->orderBy('id')] : [],
            ]))
            ->get();

        $sortKey = match ($type) {
            MediaItemType::Album => fn (MediaItem $album): array => [$album->year === null, $album->year, mb_strtolower($album->title_sort ?? $album->title), $album->id],
            MediaItemType::Track => fn (MediaItem $track): array => [$track->parent_index ?? 0, $track->index === null, $track->index, $track->id],
            default => fn (MediaItem $child): array => [$child->index === null, $child->index, $child->id],
        };

        return $children->sort(fn (MediaItem $a, MediaItem $b): int => $sortKey($a) <=> $sortKey($b))->values();
    }

    /**
     * The library (its default tab), then the show and season or artist and album the index holds, then the
     * item itself.
     *
     * @return list<array{title: string, href: string}>
     */
    private function breadcrumbs(ItemFamily $family): array
    {
        $library = $family->item->library;
        $crumbs = [['title' => $library->title, 'href' => route('libraries.show', $library, false)]];

        foreach ([$family->show, $family->season, $family->artist, $family->album, $family->item] as $item) {
            if ($item !== null) {
                $crumbs[] = ['title' => $item->title, 'href' => route('items.show', $item, false)];
            }
        }

        return $crumbs;
    }
}
