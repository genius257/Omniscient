<?php

namespace App\Services\ItemPage;

use App\Contracts\ServerItem;
use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Models\MediaVersion;

/**
 * The two cards under a track's hero (user-approved layout T3): "Tags" (the album artist when the track names
 * another, the album's release type, genres, styles, moods and record label, Last.fm listeners) and "Audio"
 * (codec, sample rate, bit depth, bitrate, channels, loudness and ReplayGain of the first version's main audio
 * stream). Rows without a value are left out, and so is a card without rows; other item types get no cards.
 * Values that the Tracks tab can filter by link there (`FilterLinks`).
 *
 * @phpstan-import-type HeroText from FilterLinks
 *
 * @phpstan-type FactRow array{label: string, values: list<HeroText>}
 * @phpstan-type FactCard array{title: string, rows: list<FactRow>}
 */
final class TrackCardsPresenter
{
    public function __construct(private readonly VersionsPresenter $versions) {}

    /**
     * @return list<FactCard>
     */
    public function present(ItemFamily $family): array
    {
        if ($family->item->type !== MediaItemType::Track) {
            return [];
        }

        $links = FilterLinks::for($family->item);
        $cards = [];

        foreach (['Tags' => $this->tags($family, $links), 'Audio' => $this->audio($family->item, $links)] as $title => $rows) {
            if ($rows !== []) {
                $cards[] = ['title' => $title, 'rows' => $rows];
            }
        }

        return $cards;
    }

    /**
     * Genres and moods are the track's own, else its album's; release type, styles and record label are the
     * album's.
     *
     * @return list<FactRow>
     */
    private function tags(ItemFamily $family, FilterLinks $links): array
    {
        $track = $family->item;
        $album = $family->album;
        $albumArtist = $family->artist->title ?? $track->grandparent_title;
        $listeners = $track->rating_count;

        return self::rows([
            'Album artist' => [FilterLinks::plain($track->original_title !== null && $track->original_title !== $albumArtist ? $albumArtist : null)],
            'Release type' => self::plainValues(HeroPresenter::releaseTypes($album)),
            'Genres' => array_map($links->genre(...), $track->tagValues(ServerItem::GENRE) ?: ($album?->tagValues(ServerItem::GENRE) ?? [])),
            'Styles' => self::plainValues($album?->tagValues(ServerItem::STYLE) ?? []),
            'Moods' => self::plainValues($track->tagValues(ServerItem::MOOD) ?: ($album?->tagValues(ServerItem::MOOD) ?? [])),
            'Record label' => [$links->studio($album?->studio)],
            'Last.fm listeners' => [FilterLinks::plain($listeners === null ? null : number_format($listeners))],
        ]);
    }

    /**
     * From the first version's main audio stream; without stream details (not read yet) from the version.
     *
     * @return list<FactRow>
     */
    private function audio(MediaItem $track, FilterLinks $links): array
    {
        $version = $track->versions->first();

        if (! $version instanceof MediaVersion) {
            return [];
        }

        $stream = $this->versions->mainAudioStream($version);

        return self::rows([
            'Codec' => [$links->format($stream->codec ?? $version->audio_codec, $stream->profile ?? $version->audio_profile)],
            'Sample rate' => [FilterLinks::plain(Formats::sampleRate($stream?->sampling_rate))],
            'Bit depth' => [FilterLinks::plain(Formats::bitDepth($stream?->bit_depth))],
            'Bitrate' => [FilterLinks::plain(Formats::kilobits($stream->bitrate ?? $version->bitrate))],
            'Channels' => [FilterLinks::plain(Formats::channelLayout($stream?->audio_channel_layout, $stream->channels ?? $version->audio_channels))],
            'Loudness' => self::plainValues(Formats::loudness($stream?->loudness, $stream?->loudness_range)),
            'ReplayGain' => self::plainValues(Formats::replayGain($stream?->gain, $stream?->album_gain)),
        ]);
    }

    /**
     * @param  list<string>  $values
     * @return list<HeroText|null>
     */
    private static function plainValues(array $values): array
    {
        return array_map(FilterLinks::plain(...), $values);
    }

    /**
     * The rows that have a value, each with the values that have text.
     *
     * @param  array<string, list<HeroText|null>>  $rows  label => values
     * @return list<FactRow>
     */
    private static function rows(array $rows): array
    {
        $present = [];

        foreach ($rows as $label => $values) {
            $values = array_values(array_filter($values, fn (?array $value): bool => $value !== null));

            if ($values !== []) {
                $present[] = ['label' => $label, 'values' => $values];
            }
        }

        return $present;
    }
}
