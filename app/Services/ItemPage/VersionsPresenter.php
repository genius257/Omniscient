<?php

namespace App\Services\ItemPage;

use App\Contracts\ServerItemStream;
use App\Models\MediaItem;
use App\Models\MediaPart;
use App\Models\MediaStream;
use App\Models\MediaVersion;
use Illuminate\Database\Eloquent\Collection;

/**
 * The media info table: an item's versions, numbered 1..n, each with its streams (video, audio, subtitles,
 * then in the server's order) and, for admins, its files (SPEC Q10). Versions without stream details (items
 * whose details were not read yet) get rows built from the version itself.
 *
 * @phpstan-type StreamRow array{kind: 'video'|'audio'|'subtitle', label: string, codec: string, details: string|null, language: string|null, flags: list<string>}
 * @phpstan-type FileRow array{path: string, size: string|null}
 * @phpstan-type VersionRow array{id: int, number: int, label: string, streams: list<StreamRow>, files: list<FileRow>|null}
 */
final class VersionsPresenter
{
    /**
     * Stream titles that only repeat a flag; they are not shown as a subtitle's details.
     */
    private const array FLAG_WORDS = ['default', 'forced', 'sdh', 'cc', 'commentary', 'external'];

    /**
     * @return list<VersionRow>
     */
    public function present(MediaItem $item, bool $canSeeFiles): array
    {
        $rows = [];

        foreach ($item->versions->values() as $position => $version) {
            $rows[] = [
                'id' => $version->id,
                'number' => $position + 1,
                'label' => implode(' · ', $this->labelParts($version)),
                'streams' => $this->streams($version),
                'files' => $canSeeFiles ? $this->files($version) : null,
            ];
        }

        return $rows;
    }

    /**
     * The version a title's key facts describe: the highest resolution, then the highest bitrate, then the
     * first listed.
     *
     * @param  Collection<int, MediaVersion>  $versions
     */
    public function best(Collection $versions): ?MediaVersion
    {
        $best = null;

        foreach ($versions as $version) {
            if ($best === null || [Formats::resolutionRank($version->video_resolution), $version->bitrate ?? 0] > [Formats::resolutionRank($best->video_resolution), $best->bitrate ?? 0]) {
                $best = $version;
            }
        }

        return $best;
    }

    /**
     * The main audio of a version for the hero: its label ("TrueHD Atmos 7.1") and the stored codec and
     * channel count it describes, from its default (else first) audio stream or, without stream details,
     * from the version. Null when the codec is unknown.
     *
     * @return array{label: string, codec: string, channels: int|null}|null
     */
    public function mainAudio(MediaVersion $version): ?array
    {
        $stream = $this->mainAudioStream($version);

        if ($stream === null) {
            $codec = $version->audio_codec;
            $label = Formats::codec($codec, $version->audio_profile);
            $channels = $version->audio_channels;
        } else {
            $codec = $stream->codec;
            $label = $this->audioCodec($stream);
            $channels = $stream->channels ?? $version->audio_channels;
        }

        if ($codec === null || $label === null) {
            return null;
        }

        return [
            'label' => implode(' ', Formats::present([$label, Formats::channels($channels)])),
            'codec' => $codec,
            'channels' => $channels,
        ];
    }

    /**
     * A version's default audio stream, else its first; null without stream details.
     */
    public function mainAudioStream(MediaVersion $version): ?MediaStream
    {
        $audio = $version->streams->where('stream_type', ServerItemStream::AUDIO);

        return $audio->firstWhere('is_default', true) ?? $audio->first();
    }

    /**
     * "4K", "MKV" and the total size of the version's files.
     *
     * @return list<string>
     */
    private function labelParts(MediaVersion $version): array
    {
        $sizes = $version->parts->pluck('size')->filter(fn (?int $size): bool => $size !== null);

        return Formats::present([
            Formats::resolution($version->video_resolution),
            $version->container === null ? null : strtoupper($version->container),
            $sizes->isEmpty() ? null : Formats::size((int) $sizes->sum()),
        ]);
    }

    /**
     * @return list<StreamRow>
     */
    private function streams(MediaVersion $version): array
    {
        if ($version->streams->isEmpty()) {
            return $this->versionStreams($version);
        }

        $order = [ServerItemStream::VIDEO => 0, ServerItemStream::AUDIO => 1, ServerItemStream::SUBTITLE => 2];
        $rows = [];

        foreach ($version->streams->sortBy(fn (MediaStream $stream): array => [$order[$stream->stream_type] ?? 3, $stream->id]) as $stream) {
            $row = match ($stream->stream_type) {
                ServerItemStream::VIDEO => $this->videoRow($version, $stream),
                ServerItemStream::AUDIO => $this->audioRow($stream),
                ServerItemStream::SUBTITLE => $this->subtitleRow($stream),
                default => null,
            };

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * A video row and an audio row from the version's own fields, for versions without stream details.
     *
     * @return list<StreamRow>
     */
    private function versionStreams(MediaVersion $version): array
    {
        $rows = [];
        $video = Formats::videoCodec($version->video_codec, $version->video_profile);
        $audio = Formats::codec($version->audio_codec, $version->audio_profile);

        if ($video !== null) {
            $rows[] = $this->row('video', $video, Formats::present([
                $this->dimensions($version),
                Formats::hdr($version->hdr),
                $version->video_frame_rate,
            ]), null, []);
        }

        if ($audio !== null) {
            $rows[] = $this->row('audio', $audio, Formats::present([
                Formats::channels($version->audio_channels),
                $video === null ? Formats::kilobits($version->bitrate) : null,
            ]), null, []);
        }

        return $rows;
    }

    /**
     * @return StreamRow
     */
    private function videoRow(MediaVersion $version, MediaStream $stream): array
    {
        return $this->row('video', Formats::videoCodec($stream->codec, $stream->profile ?? $version->video_profile) ?? 'Unknown', Formats::present([
            $this->dimensions($version),
            implode(', ', $this->hdrLabels($version, $stream)),
            Formats::frameRate($stream->frame_rate) ?? $version->video_frame_rate,
            Formats::megabits($stream->bitrate),
        ]), null, $this->flags($stream));
    }

    /**
     * @return StreamRow
     */
    private function audioRow(MediaStream $stream): array
    {
        return $this->row('audio', $this->audioCodec($stream) ?? 'Unknown', Formats::present([
            Formats::channels($stream->channels),
            Formats::kilobits($stream->bitrate),
        ]), $this->language($stream), $this->flags($stream));
    }

    /**
     * Subtitles show the stream's title as details, unless it only names a flag ("Forced", "SDH").
     *
     * @return StreamRow
     */
    private function subtitleRow(MediaStream $stream): array
    {
        $title = trim($stream->title ?? '');

        return $this->row(
            'subtitle',
            Formats::codec($stream->codec) ?? 'Unknown',
            $title === '' || in_array(strtolower($title), self::FLAG_WORDS, true) ? [] : [$title],
            $this->language($stream),
            $this->flags($stream),
        );
    }

    /**
     * @param  'video'|'audio'|'subtitle'  $kind
     * @param  list<string>  $details
     * @param  list<string>  $flags
     * @return StreamRow
     */
    private function row(string $kind, string $codec, array $details, ?string $language, array $flags): array
    {
        return [
            'kind' => $kind,
            'label' => match ($kind) {
                'video' => 'Video',
                'audio' => 'Audio',
                'subtitle' => 'Subtitles',
            },
            'codec' => $codec,
            'details' => $details === [] ? null : implode(' · ', $details),
            'language' => $language,
            'flags' => $flags,
        ];
    }

    /**
     * "TrueHD Atmos" when the stream's title names Atmos, else the codec label.
     */
    private function audioCodec(MediaStream $stream): ?string
    {
        $codec = Formats::codec($stream->codec, $stream->profile);
        $titles = strtolower(($stream->extended_display_title ?? '').' '.($stream->display_title ?? '').' '.($stream->title ?? ''));

        return $codec !== null && str_contains($titles, 'atmos') ? "{$codec} Atmos" : $codec;
    }

    /**
     * The version's HDR format, plus the fallback layer a Dolby Vision stream's title names ("DoVi/HDR10").
     *
     * @return list<string>
     */
    private function hdrLabels(MediaVersion $version, MediaStream $stream): array
    {
        $labels = Formats::present([Formats::hdr($version->hdr)]);

        if ($version->hdr === 'dolby_vision') {
            $titles = strtoupper(($stream->extended_display_title ?? '').' '.($stream->display_title ?? ''));

            $labels = [...$labels, ...Formats::present([match (true) {
                str_contains($titles, 'HDR10+') => 'HDR10+',
                str_contains($titles, 'HDR10') => 'HDR10',
                str_contains($titles, 'HLG') => 'HLG',
                default => null,
            }])];
        }

        return $labels;
    }

    /**
     * In this order: default, forced, SDH (hearing impaired, or the title says SDH), commentary (the title
     * says so) and external (a sidecar file).
     *
     * @return list<string>
     */
    private function flags(MediaStream $stream): array
    {
        $title = $stream->title ?? '';

        return array_keys(array_filter([
            'default' => $stream->is_default,
            'forced' => $stream->is_forced,
            'SDH' => $stream->is_hearing_impaired || preg_match('/\bSDH\b/i', $title) === 1,
            'commentary' => stripos($title, 'commentary') !== false,
            'external' => $stream->is_external,
        ]));
    }

    private function language(MediaStream $stream): ?string
    {
        return $stream->language ?? $stream->language_code;
    }

    private function dimensions(MediaVersion $version): ?string
    {
        return $version->width !== null && $version->height !== null ? "{$version->width}×{$version->height}" : null;
    }

    /**
     * @return list<FileRow>
     */
    private function files(MediaVersion $version): array
    {
        return array_values($version->parts
            ->filter(fn (MediaPart $part): bool => $part->file !== null)
            ->map(fn (MediaPart $part): array => ['path' => (string) $part->file, 'size' => Formats::size($part->size)])
            ->all());
    }
}
