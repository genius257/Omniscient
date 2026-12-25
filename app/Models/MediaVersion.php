<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $media_item_id
 * @property int|null $plex_media_id
 * @property string|null $video_resolution
 * @property int|null $width
 * @property int|null $height
 * @property string|null $video_codec
 * @property string|null $video_profile
 * @property string|null $video_frame_rate
 * @property string|null $hdr dolby_vision, hdr10, hdr10_plus, hlg, or null for SDR/unknown
 * @property string|null $audio_codec
 * @property int|null $audio_channels
 * @property string|null $audio_profile
 * @property int|null $bitrate kbit/s
 * @property string|null $container
 * @property int|null $duration milliseconds
 * @property-read MediaItem $mediaItem
 * @property-read Collection<int, MediaPart> $parts
 * @property-read Collection<int, MediaStream> $streams
 *
 * One version of an item (Plex: Media). Two or more versions are a duplicate candidate (SPEC Q37).
 */
#[Guarded(['id'])]
class MediaVersion extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<MediaItem, $this>
     */
    public function mediaItem(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class);
    }

    /**
     * @return HasMany<MediaPart, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(MediaPart::class);
    }

    /**
     * @return HasMany<MediaStream, $this>
     */
    public function streams(): HasMany
    {
        return $this->hasMany(MediaStream::class);
    }
}
