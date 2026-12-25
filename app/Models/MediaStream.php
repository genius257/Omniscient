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
 * @property string|null $title the stream's own title from the file, e.g. "Commentary" or "SDH"
 * @property string|null $extended_display_title e.g. "English (Dolby TrueHD Atmos 7.1)" or "4K DoVi/HDR10 (HEVC Main 10)"
 * @property string|null $language display name, e.g. "English"
 * @property string|null $profile codec profile, e.g. "main 10" (video) or "ma" (DTS-HD MA)
 * @property int|null $bitrate kb/s
 * @property string|null $frame_rate video streams: exact frames per second, e.g. "23.976"
 * @property bool $is_forced
 * @property bool $is_hearing_impaired SDH subtitles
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
            'is_forced' => 'boolean',
            'is_hearing_impaired' => 'boolean',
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
