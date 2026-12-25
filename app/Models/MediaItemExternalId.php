<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $media_item_id
 * @property string $provider imdb, tmdb, tvdb or mbid
 * @property string $value
 * @property-read MediaItem $mediaItem
 */
#[Guarded(['id'])]
class MediaItemExternalId extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<MediaItem, $this>
     */
    public function mediaItem(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class);
    }
}
