<?php

namespace App\Services\ItemPage;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Models\MediaVersion;
use App\Support\MediaCard;
use Illuminate\Database\Eloquent\Collection;

/**
 * The child items section: a show's seasons and an artist's albums as card grids, a season's episodes as rows,
 * an album's tracks as one table with a part per disc. Null when the item has no children in the index.
 *
 * @phpstan-type EpisodeRow array{id: int, href: string, number: string, title: string, summary: string|null, aired: string|null, duration: string|null, thumbUrl: string|null, highlights: list<string>}
 * @phpstan-type TrackRow array{id: int, href: string, number: int|null, title: string, artist: string|null, duration: string|null, format: string|null}
 * @phpstan-type Children array{layout: 'grid', title: string, items: list<array{id: int, type: string, title: string, subtitle: string|null, href: string, thumbUrl: string|null, shape: 'poster'|'wide'|'square'|'round'}>}|array{layout: 'episodes', title: string, items: list<EpisodeRow>}|array{layout: 'tracks', title: string, discs: list<array{number: int|null, tracks: list<TrackRow>}>}
 */
final class ChildrenPresenter
{
    public function __construct(private readonly VersionsPresenter $versions) {}

    /**
     * @return Children|null
     */
    public function present(ItemFamily $family): ?array
    {
        $children = $family->children;

        if ($children->isEmpty()) {
            return null;
        }

        return match ($family->item->type) {
            MediaItemType::Show => ['layout' => 'grid', 'title' => 'Seasons', 'items' => $this->cards($children)],
            MediaItemType::Artist => ['layout' => 'grid', 'title' => 'Albums', 'items' => $this->cards($children)],
            MediaItemType::Season => ['layout' => 'episodes', 'title' => 'Episodes', 'items' => array_values($children->map($this->episode(...))->all())],
            MediaItemType::Album => ['layout' => 'tracks', 'title' => 'Tracks', 'discs' => $this->discs($family)],
            default => null,
        };
    }

    /**
     * The children as cards. An artist's albums show only their year: the artist's name is the page's title.
     *
     * @param  Collection<int, MediaItem>  $children
     * @return list<array{id: int, type: string, title: string, subtitle: string|null, href: string, thumbUrl: string|null, shape: 'poster'|'wide'|'square'|'round'}>
     */
    private function cards(Collection $children): array
    {
        $cards = [];

        foreach ($children as $child) {
            $card = MediaCard::from($child);

            if ($child->type === MediaItemType::Album) {
                $card['subtitle'] = $child->year !== null ? (string) $child->year : null;
            }

            $cards[] = $card;
        }

        return $cards;
    }

    /**
     * @return EpisodeRow
     */
    private function episode(MediaItem $episode): array
    {
        $best = $this->versions->best($episode->versions);

        return [
            'id' => $episode->id,
            'href' => route('items.show', $episode, false),
            'number' => $episode->index === null ? '' : sprintf('E%02d', $episode->index),
            'title' => $episode->title,
            'summary' => $episode->summary,
            'aired' => Formats::date($episode->originally_available_at),
            'duration' => Formats::duration($episode->duration ?? $best?->duration),
            'thumbUrl' => $episode->artworkUrl('thumb', 320),
            'highlights' => $best instanceof MediaVersion
                ? Formats::present([Formats::resolution($best->video_resolution), Formats::hdr($best->hdr)])
                : [],
        ];
    }

    /**
     * Tracks grouped by disc; a single group numbered null when the album has one disc. The track artist is
     * only named when it differs from the album artist. The format reads "FLAC 24/96 · 2,911 kb/s": bit depth
     * and sample rate from the main audio stream when both are known (lossy formats have no bit depth).
     *
     * @return list<array{number: int|null, tracks: list<TrackRow>}>
     */
    private function discs(ItemFamily $family): array
    {
        $albumArtist = $family->artist->title ?? $family->item->parent_title;
        $discs = $family->children->groupBy(fn (MediaItem $track): int => $track->parent_index ?? 0);
        $groups = [];

        foreach ($discs as $disc => $tracks) {
            $groups[] = [
                'number' => $discs->count() > 1 ? (int) $disc : null,
                'tracks' => array_values($tracks->map(function (MediaItem $track) use ($albumArtist): array {
                    $version = $track->versions->first();
                    $stream = $version === null ? null : $this->versions->mainAudioStream($version);
                    $artist = $track->original_title ?? $track->grandparent_title;
                    $codec = implode(' ', Formats::present([
                        Formats::codec($version?->audio_codec, $version?->audio_profile),
                        Formats::audioResolution($stream?->bit_depth, $stream?->sampling_rate),
                    ]));
                    $format = Formats::present([$codec, Formats::kilobits($version?->bitrate)]);

                    return [
                        'id' => $track->id,
                        'href' => route('items.show', $track, false),
                        'number' => $track->index,
                        'title' => $track->title,
                        'artist' => $artist !== null && $artist !== $albumArtist ? $artist : null,
                        'duration' => Formats::clock($track->duration ?? $version?->duration),
                        'format' => $format === [] ? null : implode(' · ', $format),
                    ];
                })->all()),
            ];
        }

        return $groups;
    }
}
