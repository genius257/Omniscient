<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $media_version_id
 * @property int $stream_type 1 video, 2 audio, 3 subtitle
 * @property string|null $codec
 * @property string|null $language_code ISO 639-2, e.g. "eng"
 * @property string|null $language_tag BCP 47, e.g. "en"
 * @property int|null $channels
 * @property bool $is_default
 * @property bool $is_external sidecar subtitle file
 * @property string|null $display_title
 * @property-read MediaVersion $version
 */
#[Guarded(['id'])]
class MediaStream extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_external' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<MediaVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(MediaVersion::class, 'media_version_id');
    }
}
