<?php

namespace App\Services\Catalog;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * The items a catalog page lists before filters: one type in one or more libraries, optionally matching a
 * search text (titles, and the track artist for tracks).
 */
final class CatalogScope
{
    /**
     * @param  list<int>  $libraryIds
     */
    public function __construct(
        public readonly array $libraryIds,
        public readonly MediaItemType $type,
        public readonly ?string $text = null,
    ) {}

    /**
     * @return Builder<MediaItem>
     */
    public function query(): Builder
    {
        $query = MediaItem::query()
            ->whereIn('media_items.library_id', $this->libraryIds)
            ->where('media_items.type', $this->type->value);

        if ($this->text !== null) {
            $pattern = TextMatch::contains($this->text);

            $query->where(function (Builder $query) use ($pattern): void {
                TextMatch::where($query, 'media_items.title', $pattern);

                if ($this->type === MediaItemType::Track) {
                    TextMatch::where($query, 'media_items.original_title', $pattern, 'or');
                }
            });
        }

        return $query;
    }
}
