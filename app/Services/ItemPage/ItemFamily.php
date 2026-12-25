<?php

namespace App\Services\ItemPage;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * An item with the relatives its page shows, all from the item's own library: its show and season (seasons,
 * episodes) or artist and album (albums, tracks), and its children (a show's seasons, a season's episodes, an
 * artist's albums, an album's tracks) in display order. Relatives the index does not hold are null.
 */
final readonly class ItemFamily
{
    /**
     * @param  Collection<int, MediaItem>  $children
     */
    public function __construct(
        public MediaItem $item,
        public ?MediaItem $show,
        public ?MediaItem $season,
        public ?MediaItem $artist,
        public ?MediaItem $album,
        public Collection $children,
    ) {}

    /**
     * The item whose background the page falls back to: the show for seasons and episodes, the artist for
     * albums and tracks.
     */
    public function backdropParent(): ?MediaItem
    {
        return match ($this->item->type) {
            MediaItemType::Season, MediaItemType::Episode => $this->show,
            MediaItemType::Album, MediaItemType::Track => $this->artist,
            default => null,
        };
    }
}
