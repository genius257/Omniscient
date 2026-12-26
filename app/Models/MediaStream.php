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
 * @property int|null $sampling_rate audio streams: Hz, e.g. 44100
 * @property int|null $bit_depth audio streams: e.g. 24 (lossy codecs have none)
 * @property string|null $audio_channel_layout audio streams: e.g. "stereo" or "5.1(side)"
 * @property float|null $loudness audio streams: integrated loudness in LUFS, e.g. -9.21
 * @property float|null $loudness_range audio streams: loudness range in LU
 * @property float|null $gain audio streams: ReplayGain-style track gain in dB
 * @property float|null $album_gain audio streams: ReplayGain-style album gain in dB
 * @property float|null $peak audio streams: track peak, 1 is full scale (may exceed 1)
 * @property float|null $album_peak audio streams: album peak, like `peak`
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
            'loudness' => 'float',
            'loudness_range' => 'float',
            'gain' => 'float',
            'album_gain' => 'float',
            'peak' => 'float',
            'album_peak' => 'float',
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
