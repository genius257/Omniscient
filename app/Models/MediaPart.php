<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $media_version_id
 * @property int $media_item_id
 * @property int|null $plex_part_id
 * @property string|null $file path on the media server (admins only)
 * @property int|null $size bytes
 * @property string|null $container
 * @property int|null $duration milliseconds
 * @property-read MediaVersion $version
 *
 * One file of a version (Plex: Part).
 */
#[Guarded(['id'])]
class MediaPart extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<MediaVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'media_version_id');
    }
}
