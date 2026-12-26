<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $media_item_id
 * @property string $kind actor, director or writer
 * @property string $name
 * @property string|null $role the character an actor plays
 * @property string|null $thumb the server's photo: usually a URL on Plex's metadata servers, sometimes a server path
 * @property int $position order within the kind, as the server lists them
 * @property-read MediaItem $mediaItem
 *
 * Cast and crew of a movie, show or episode, from the server's `Role`, `Director` and `Writer` tags.
 */
#[Guarded(['id'])]
class MediaItemPerson extends Model
{
    public $timestamps = false;

    protected $table = 'media_item_people';

    /**
     * @return BelongsTo<MediaItem, $this>
     */
    public function mediaItem(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class);
    }

    /**
     * Relative URL of the person's photo in Omniscient's artwork cache, or null when the server has none.
     */
    public function photoUrl(): ?string
    {
        if ($this->thumb === null || $this->thumb === '') {
            return null;
        }

        return route('artwork.person', ['mediaItemPerson' => $this->id], false);
    }
}
