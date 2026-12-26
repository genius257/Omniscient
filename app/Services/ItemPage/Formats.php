<?php

namespace App\Services\ItemPage;

use Carbon\CarbonInterface;

/**
 * Display strings for the item page (English): durations, sizes, bitrates, dates, counts and the labels of
 * codecs, resolutions, HDR formats and channel layouts.
 */
final class Formats
{
    /**
     * Codec labels by the server's codec name; unknown codecs are shown upper-cased.
     */
    private const array CODECS = [
        'hevc' => 'HEVC',
        'h265' => 'HEVC',
        'h264' => 'H.264',
        'av1' => 'AV1',
        'vc1' => 'VC-1',
        'mpeg2video' => 'MPEG-2',
        'mpeg4' => 'MPEG-4',
        'vp9' => 'VP9',
        'truehd' => 'TrueHD',
        'eac3' => 'E-AC3',
        'ac3' => 'AC3',
        'dca' => 'DTS',
        'dts' => 'DTS',
        'aac' => 'AAC',
        'flac' => 'FLAC',
        'alac' => 'ALAC',
        'opus' => 'Opus',
        'mp3' => 'MP3',
        'pcm' => 'PCM',
        'vorbis' => 'Vorbis',
        'srt' => 'SRT',
        'subrip' => 'SRT',
        'pgs' => 'PGS',
        'hdmv_pgs_subtitle' => 'PGS',
        'ass' => 'ASS',
        'ssa' => 'SSA',
        'vobsub' => 'VobSub',
        'dvd_subtitle' => 'VobSub',
        'mov_text' => 'mov_text',
        'webvtt' => 'WebVTT',
        'vtt' => 'WebVTT',
    ];

    /**
     * DTS variants by the audio profile the server reports.
     */
    private const array DTS_PROFILES = [
        'ma' => 'DTS-HD MA',
        'hra' => 'DTS-HD HRA',
    ];

    private const array HDR = [
        'dolby_vision' => 'Dolby Vision',
        'hdr10_plus' => 'HDR10+',
        'hdr10' => 'HDR10',
        'hlg' => 'HLG',
    ];

    /**
     * Resolution labels (the library filters use the same ones), best first.
     */
    private const array RESOLUTIONS = [
        '8k' => '8K',
        '4k' => '4K',
        '1080' => '1080p',
        '720' => '720p',
        '576' => '576p',
        '480' => '480p',
        'sd' => 'SD',
    ];

    private const array CHANNELS = [
        1 => 'Mono',
        2 => 'Stereo',
        6 => '5.1',
        8 => '7.1',
    ];

    /**
     * "2 h 4 min", "2 h" or "42 min"; null when unknown.
     */
    public static function duration(?int $milliseconds): ?string
    {
        if ($milliseconds === null || $milliseconds <= 0) {
            return null;
        }

        $minutes = max(1, (int) round($milliseconds / 60000));
        $hours = intdiv($minutes, 60);
        $minutes %= 60;

        return match (true) {
            $hours === 0 => "{$minutes} min",
            $minutes === 0 => "{$hours} h",
            default => "{$hours} h {$minutes} min",
        };
    }

    /**
     * A track length: "3:45", or "1:02:03" from an hour on; null when unknown.
     */
    public static function clock(?int $milliseconds): ?string
    {
        if ($milliseconds === null || $milliseconds <= 0) {
            return null;
        }

        $seconds = (int) round($milliseconds / 1000);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60)
            : sprintf('%d:%02d', $minutes, $seconds % 60);
    }

    /**
     * File sizes in decimal units: "58.9 GB", "1.2 TB", "450 MB".
     */
    public static function size(?int $bytes): ?string
    {
        return match (true) {
            $bytes === null || $bytes < 0 => null,
            $bytes >= 1e12 => number_format($bytes / 1e12, 1).' TB',
            $bytes >= 1e9 => number_format($bytes / 1e9, 1).' GB',
            $bytes >= 1e6 => number_format($bytes / 1e6).' MB',
            $bytes >= 1e3 => number_format($bytes / 1e3).' KB',
            default => "{$bytes} B",
        };
    }

    /**
     * "1,411 kb/s".
     */
    public static function kilobits(?int $kilobitsPerSecond): ?string
    {
        return $kilobitsPerSecond === null || $kilobitsPerSecond <= 0 ? null : number_format($kilobitsPerSecond).' kb/s';
    }

    /**
     * "61.2 Mb/s"; rates under 1 Mb/s stay in kb/s.
     */
    public static function megabits(?int $kilobitsPerSecond): ?string
    {
        if ($kilobitsPerSecond !== null && $kilobitsPerSecond >= 1000) {
            return number_format($kilobitsPerSecond / 1000, 1).' Mb/s';
        }

        return self::kilobits($kilobitsPerSecond);
    }

    /**
     * "23.976 fps", "25 fps", "29.97 fps" (no trailing zeros); null when unknown.
     */
    public static function frameRate(int|float|string|null $framesPerSecond): ?string
    {
        if (! is_numeric($framesPerSecond) || (float) $framesPerSecond <= 0) {
            return null;
        }

        return rtrim(rtrim(number_format((float) $framesPerSecond, 3, '.', ''), '0'), '.').' fps';
    }

    /**
     * "2024-05-12".
     */
    public static function date(?CarbonInterface $date): ?string
    {
        return $date?->format('Y-m-d');
    }

    /**
     * "1 season", "3 seasons", "1,204 tracks".
     */
    public static function count(int $count, string $noun): string
    {
        return number_format($count).' '.$noun.($count === 1 ? '' : 's');
    }

    /**
     * "HEVC", "TrueHD", "DTS-HD MA" (DTS with the MA profile); upper-cased when unknown.
     */
    public static function codec(?string $codec, ?string $profile = null): ?string
    {
        if ($codec === null || trim($codec) === '') {
            return null;
        }

        $codec = strtolower(trim($codec));

        if (($codec === 'dca' || $codec === 'dts') && isset(self::DTS_PROFILES[strtolower($profile ?? '')])) {
            return self::DTS_PROFILES[strtolower($profile ?? '')];
        }

        return self::CODECS[$codec] ?? strtoupper($codec);
    }

    /**
     * A video codec with its profile: "HEVC Main 10", "H.264 High".
     */
    public static function videoCodec(?string $codec, ?string $profile): ?string
    {
        $label = self::codec($codec);
        $profile = trim($profile ?? '');

        return $label === null || $profile === '' ? $label : $label.' '.ucwords(strtolower($profile));
    }

    public static function resolution(?string $resolution): ?string
    {
        if ($resolution === null || trim($resolution) === '') {
            return null;
        }

        $resolution = strtolower(trim($resolution));

        return self::RESOLUTIONS[$resolution] ?? (ctype_digit($resolution) ? "{$resolution}p" : strtoupper($resolution));
    }

    /**
     * How good a resolution is, for picking a title's best version (higher is better; unknown is 0).
     */
    public static function resolutionRank(?string $resolution): int
    {
        // PHP stores the numeric keys ("1080") as integers.
        $position = array_search(strtolower($resolution ?? ''), array_map(strval(...), array_keys(self::RESOLUTIONS)), true);

        return $position === false ? 0 : count(self::RESOLUTIONS) - $position;
    }

    public static function hdr(?string $hdr): ?string
    {
        return $hdr === null ? null : self::HDR[$hdr] ?? null;
    }

    /**
     * "Mono", "Stereo", "5.1", "7.1" or "3 channels".
     */
    public static function channels(?int $channels): ?string
    {
        if ($channels === null || $channels <= 0) {
            return null;
        }

        return self::CHANNELS[$channels] ?? self::count($channels, 'channel');
    }

    /**
     * A channel layout as the server names it ("stereo" -> "Stereo", "5.1(side)" -> "5.1 (side)"), else the
     * channel count's label.
     */
    public static function channelLayout(?string $layout, ?int $channels): ?string
    {
        $layout = trim($layout ?? '');

        return $layout === '' ? self::channels($channels) : ucfirst((string) preg_replace('/\s*\(/', ' (', $layout));
    }

    /**
     * "96 kHz", "44.1 kHz".
     */
    public static function sampleRate(?int $hertz): ?string
    {
        $kilohertz = self::kilohertz($hertz);

        return $kilohertz === null ? null : "{$kilohertz} kHz";
    }

    /**
     * "24-bit".
     */
    public static function bitDepth(?int $bits): ?string
    {
        return $bits === null || $bits <= 0 ? null : "{$bits}-bit";
    }

    /**
     * Bit depth and sample rate in short, "24/96" or "16/44.1"; null unless both are known (lossy formats
     * have no bit depth).
     */
    public static function audioResolution(?int $bits, ?int $hertz): ?string
    {
        $kilohertz = self::kilohertz($hertz);

        return $bits === null || $bits <= 0 || $kilohertz === null ? null : "{$bits}/{$kilohertz}";
    }

    /**
     * The parts of "-9.2 LUFS, range 6.1 LU" that are known ("Range 6.1 LU" alone).
     *
     * @return list<string>
     */
    public static function loudness(?float $lufs, ?float $range): array
    {
        $parts = self::present([
            $lufs === null ? null : self::decimal($lufs).' LUFS',
            $range === null ? null : 'range '.self::decimal($range).' LU',
        ]);

        return $parts === [] ? [] : [ucfirst($parts[0]), ...array_slice($parts, 1)];
    }

    /**
     * The parts of "track -4.8 dB, album -5.1 dB" that are known (gains above zero get a plus sign).
     *
     * @return list<string>
     */
    public static function replayGain(?float $track, ?float $album): array
    {
        return self::present([
            $track === null ? null : 'track '.self::decibels($track),
            $album === null ? null : 'album '.self::decibels($album),
        ]);
    }

    /**
     * "First Last" -> "FL", "Cher" -> "C".
     */
    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [''];
        $first = mb_substr($words[0], 0, 1);
        $last = count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    /**
     * Kilohertz without trailing zeros: 96000 -> "96", 44100 -> "44.1", 22050 -> "22.05".
     */
    private static function kilohertz(?int $hertz): ?string
    {
        return $hertz === null || $hertz <= 0 ? null : rtrim(rtrim(number_format($hertz / 1000, 2, '.', ''), '0'), '.');
    }

    /**
     * One decimal: "-9.2", "6.1".
     */
    private static function decimal(float $value): string
    {
        return number_format($value, 1, '.', '');
    }

    /**
     * "-4.8 dB", "+1.2 dB", "0.0 dB".
     */
    private static function decibels(float $value): string
    {
        $label = self::decimal($value);

        return ($label !== '0.0' && $value > 0 ? '+' : '').$label.' dB';
    }

    /**
     * The non-empty parts, in order.
     *
     * @param  array<array-key, string|null>  $parts
     * @return list<string>
     */
    public static function present(array $parts): array
    {
        return array_values(array_filter($parts, fn (?string $part): bool => $part !== null && $part !== ''));
    }
}
