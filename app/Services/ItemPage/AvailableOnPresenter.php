<?php

namespace App\Services\ItemPage;

use App\Models\Library;
use App\Models\MediaItem;
use App\Models\User;

/**
 * Where else the title is (SPEC Q12): every item with the same merge key in a library the viewer may see,
 * this one included, by server name and library title. Empty when this is the only copy.
 *
 * @phpstan-type Copy array{itemId: int, href: string, serverName: string, libraryTitle: string, current: bool}
 */
final class AvailableOnPresenter
{
    /**
     * @return list<Copy>
     */
    public function present(MediaItem $item, ?User $viewer): array
    {
        if ($item->merge_key === null) {
            return [];
        }

        $copies = MediaItem::query()
            ->select(['id', 'library_id'])
            ->where('merge_key', $item->merge_key)
            ->whereIn('library_id', Library::query()->visibleTo($viewer)->select('id'))
            ->with(['library:id,media_server_id,title', 'library.mediaServer:id,name'])
            ->get();

        if ($copies->count() < 2) {
            return [];
        }

        return array_values($copies
            ->map(fn (MediaItem $copy): array => [
                'itemId' => $copy->id,
                'href' => route('items.show', $copy, false),
                'serverName' => $copy->library->mediaServer->name,
                'libraryTitle' => $copy->library->title,
                'current' => $copy->id === $item->id,
            ])
            ->sortBy([['serverName', 'asc'], ['libraryTitle', 'asc'], ['itemId', 'asc']])
            ->all());
    }
}
