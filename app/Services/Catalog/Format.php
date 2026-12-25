<?php

namespace App\Services\Catalog;

use Carbon\CarbonInterface;

/**
 * Display strings for catalog filters and table cells (English). Raw values are what the index stores, which
 * are Plex's own strings (for example "hevc", "1080", "dolby_vision").
 */
final class Format
{
    /**
     * Video resolutions in their fixed display order, best first.
     *
     * @var array<int|string, string>
     */
    public const array RESOLUTIONS = [
        '4k' => '4K',
        '1080' => '1080p',
        '720' => '720p',
        '576' => '576p',
        '480' => '480p',
        'sd' => 'SD',
    ];

    /**
     * HDR kinds in their fixed display order; `sdr` stands for versions without HDR.
     *
     * @var array<string, string>
     */
    public const array HDR = [
        'dolby_vision' => 'Dolby Vision',
        'hdr10_plus' => 'HDR10+',
        'hdr10' => 'HDR10',
        'hlg' => 'HLG',
        'sdr' => 'SDR',
    ];

    /**
     * @var array<string, string>
     */
    private const array CODECS = [
        'hevc' => 'HEVC',
        'h265' => 'HEVC',
        'h264' => 'H.264',
        'av1' => 'AV1',
        'vc1' => 'VC-1',
        'mpeg2video' => 'MPEG-2',
        'mpeg2' => 'MPEG-2',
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
    ];

    public const int BYTES_PER_GB = 1024 ** 3;

    /**
     * The stored resolution values in display order (PHP turns "1080" keys into integers).
     *
     * @return list<string>
     */
    public static function resolutionValues(): array
    {
        return array_map(strval(...), array_keys(self::RESOLUTIONS));
    }

    public static function codec(?string $codec): ?string
    {
        if ($codec === null || $codec === '') {
            return null;
        }

        return self::CODECS[strtolower($codec)] ?? strtoupper($codec);
    }

    public static function resolution(?string $resolution): ?string
    {
        if ($resolution === null || $resolution === '') {
            return null;
        }

        return self::RESOLUTIONS[strtolower($resolution)] ?? $resolution;
    }

    /**
     * The HDR label of a version; null for SDR.
     */
    public static function hdr(?string $hdr): ?string
    {
        return $hdr === null ? null : self::HDR[$hdr] ?? strtoupper($hdr);
    }

    public static function channels(?int $channels): ?string
    {
        return match ($channels) {
            null => null,
            1 => 'Mono',
            2 => 'Stereo',
            6 => '5.1',
            8 => '7.1',
            default => "{$channels} channels",
        };
    }

    /**
     * "TrueHD 7.1", "AAC Stereo" or just the codec.
     */
    public static function audio(?string $codec, ?int $channels): ?string
    {
        $parts = array_filter([self::codec($codec), self::channels($channels)], fn (?string $part): bool => $part !== null);

        return $parts === [] ? null : implode(' ', $parts);
    }

    /**
     * "FLAC · 1,411 kb/s".
     */
    public static function format(?string $codec, ?int $bitrate): ?string
    {
        $parts = array_filter([self::codec($codec), $bitrate !== null ? number_format($bitrate).' kb/s' : null], fn (?string $part): bool => $part !== null);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * "58.9 GB" (binary gigabytes, as media servers show them), "734 MB" below one gigabyte.
     */
    public static function size(?int $bytes): ?string
    {
        if ($bytes === null) {
            return null;
        }

        if ($bytes >= self::BYTES_PER_GB) {
            return number_format($bytes / self::BYTES_PER_GB, 1).' GB';
        }

        return number_format($bytes / 1024 ** 2).' MB';
    }

    public static function gigabytesToBytes(float $gigabytes): int
    {
        return (int) round($gigabytes * self::BYTES_PER_GB);
    }

    /**
     * "2 h 4 min", "42 min" (milliseconds in).
     */
    public static function duration(?int $milliseconds): ?string
    {
        if ($milliseconds === null) {
            return null;
        }

        $minutes = (int) round($milliseconds / 60000);

        if ($minutes < 60) {
            return "{$minutes} min";
        }

        $remainder = $minutes % 60;

        return intdiv($minutes, 60).' h'.($remainder > 0 ? " {$remainder} min" : '');
    }

    /**
     * "3:45" or "1:02:03" (milliseconds in), for tracks.
     */
    public static function clock(?int $milliseconds): ?string
    {
        if ($milliseconds === null) {
            return null;
        }

        $seconds = (int) round($milliseconds / 1000);

        if ($seconds >= 3600) {
            return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
        }

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * "2024-05-12" in the given time zone.
     */
    public static function date(?CarbonInterface $date, ?string $timezone = null): ?string
    {
        if ($date === null) {
            return null;
        }

        return ($timezone === null ? $date : $date->copy()->setTimezone($timezone))->format('Y-m-d');
    }

    public static function number(?int $value): ?string
    {
        return $value === null ? null : number_format($value);
    }
}
