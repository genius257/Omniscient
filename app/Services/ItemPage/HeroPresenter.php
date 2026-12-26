<?php

namespace App\Services\ItemPage;

use App\Contracts\ServerItem;
use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Models\MediaVersion;
use App\Support\MediaCard;
use Illuminate\Support\Collection;

/**
 * The hero of an item page: artwork, title and the key facts per type (`meta` first line, `meta2` muted
 * second line, `highlights` as pills), plus links to the metadata sites the item is matched on. A line is a
 * list of parts (joined by " · "), each a list of segments (joined by ", ": the genres); facts the item's
 * library tab can filter by link there (`FilterLinks`). Lists of tags in a hero line (genres, styles, moods,
 * countries) show at most three values each, so the lines stay short on phones.
 *
 * @phpstan-import-type HeroText from FilterLinks
 *
 * @phpstan-type HeroItem array{id: int, type: string, title: string, originalTitle: string|null, summary: string|null, thumbUrl: string|null, artUrl: string|null, shape: 'poster'|'wide'|'square'|'round', meta: list<list<HeroText>>, meta2: list<list<HeroText>>, highlights: list<HeroText>, links: list<array{label: string, url: string}>}
 */
final class HeroPresenter
{
    /** Values per kind of tag in a hero line. */
    private const int MAX_TAGS = 3;

    public function __construct(private readonly VersionsPresenter $versions) {}

    /**
     * @return HeroItem
     */
    public function present(ItemFamily $family): array
    {
        $item = $family->item;
        $links = FilterLinks::for($item);

        return [
            'id' => $item->id,
            'type' => $item->type->value,
            'title' => $item->title,
            'originalTitle' => $this->originalTitle($item),
            'summary' => $item->summary,
            'thumbUrl' => $item->artworkUrl('thumb', 640),
            'artUrl' => $item->artworkUrl('art', 1920) ?? $family->backdropParent()?->artworkUrl('art', 1920),
            'shape' => MediaCard::shape($item->type),
            'meta' => $this->meta($family, $links),
            'meta2' => $this->meta2($family, $links),
            'highlights' => $this->highlights($family, $links),
            'links' => $this->links($family),
        ];
    }

    /**
     * Music items use `original_title` for the track artist, so only video items show it.
     */
    private function originalTitle(MediaItem $item): ?string
    {
        $isVideo = in_array($item->type, [MediaItemType::Movie, MediaItemType::Show, MediaItemType::Season, MediaItemType::Episode], true);

        return $isVideo && $item->original_title !== null && $item->original_title !== $item->title ? $item->original_title : null;
    }

    /**
     * @return list<list<HeroText>>
     */
    private function meta(ItemFamily $family, FilterLinks $links): array
    {
        $item = $family->item;

        return self::parts(match ($item->type) {
            MediaItemType::Movie => [
                [$links->year($item->year)],
                [FilterLinks::plain(Formats::duration($item->duration))],
                [$links->contentRating($item->content_rating)],
                $this->genres($item, $links),
            ],
            MediaItemType::Show => [
                [$links->year($item->year)],
                [$links->contentRating($item->content_rating)],
                $this->genres($item, $links),
            ],
            MediaItemType::Season => [
                [FilterLinks::plain($family->show->title ?? $item->parent_title)],
                [FilterLinks::plain(Formats::count($family->children->count(), 'episode'))],
                [$links->year($item->year ?? $family->children->first()?->year)],
            ],
            MediaItemType::Episode => [
                [FilterLinks::plain($family->show->title ?? $item->grandparent_title)],
                [FilterLinks::plain(MediaCard::episodeNumber($item->parent_index, $item->index))],
                [FilterLinks::plain(Formats::date($item->originally_available_at))],
                [FilterLinks::plain(Formats::duration($item->duration))],
            ],
            MediaItemType::Artist => [
                $this->genres($item, $links),
                [FilterLinks::plain(Formats::count($family->children->count(), 'album'))],
            ],
            MediaItemType::Album => [
                [FilterLinks::plain($family->artist->title ?? $item->parent_title)],
                array_map(FilterLinks::plain(...), self::releaseTypes($item)),
                [$links->year($item->year)],
                [FilterLinks::plain(Formats::count($family->children->count(), 'track'))],
                [FilterLinks::plain(Formats::duration((int) $family->children->sum('duration')))],
            ],
            MediaItemType::Track => [
                [FilterLinks::plain($item->original_title ?? $family->artist->title ?? $item->grandparent_title)],
                [FilterLinks::plain($family->album->title ?? $item->parent_title)],
                [FilterLinks::plain(Formats::clock($item->duration))],
            ],
        });
    }

    /**
     * A track's disc and number, the audience rating, an album's genres, styles and moods (its first line
     * names the artist instead) or an artist's styles and countries, the studio or record label, and when the
     * item was added.
     *
     * @return list<list<HeroText>>
     */
    private function meta2(ItemFamily $family, FilterLinks $links): array
    {
        $item = $family->item;

        return self::parts([
            [FilterLinks::plain($item->type === MediaItemType::Track ? self::trackPosition($item) : null)],
            [FilterLinks::plain($item->audience_rating === null ? null : 'Audience rating '.number_format((float) $item->audience_rating, 1))],
            ...match ($item->type) {
                MediaItemType::Album => [$this->genres($item, $links), self::plainTags($item, ServerItem::STYLE), self::plainTags($item, ServerItem::MOOD)],
                MediaItemType::Artist => [self::plainTags($item, ServerItem::STYLE), self::plainTags($item, ServerItem::COUNTRY)],
                default => [],
            },
            [$links->studio($item->studio)],
            [FilterLinks::plain($item->plex_added_at === null ? null : 'Added '.Formats::date($item->plex_added_at))],
        ]);
    }

    /**
     * An album's release type: its formats, then its subformats ("EP", "Live"). None when the album is not in
     * the index.
     *
     * @return list<string>
     */
    public static function releaseTypes(?MediaItem $album): array
    {
        return $album === null ? [] : [...$album->tagValues(ServerItem::FORMAT), ...$album->tagValues(ServerItem::SUBFORMAT)];
    }

    /**
     * "Disc 1, track 3", or "Track 3" without a disc number.
     */
    private static function trackPosition(MediaItem $track): ?string
    {
        return match (true) {
            $track->index === null => null,
            $track->parent_index === null => "Track {$track->index}",
            default => "Disc {$track->parent_index}, track {$track->index}",
        };
    }

    /**
     * @return list<HeroText>
     */
    private function highlights(ItemFamily $family, FilterLinks $links): array
    {
        $item = $family->item;

        return match ($item->type) {
            MediaItemType::Movie, MediaItemType::Episode => $this->videoHighlights($item, $links),
            MediaItemType::Show => self::segments([
                FilterLinks::plain(Formats::count($family->children->count(), 'season')),
                FilterLinks::plain($this->episodeCount($family)),
            ]),
            MediaItemType::Album => self::segments([FilterLinks::plain($this->sharedFormat($family)), FilterLinks::plain($this->sharedResolution($family))]),
            MediaItemType::Track => self::segments([$links->format($item->versions->first()?->audio_codec)]),
            MediaItemType::Season, MediaItemType::Artist => [],
        };
    }

    /**
     * Resolution, HDR and main audio of the best version, and how many versions there are when more than one.
     *
     * @return list<HeroText>
     */
    private function videoHighlights(MediaItem $item, FilterLinks $links): array
    {
        $best = $this->versions->best($item->versions);

        if (! $best instanceof MediaVersion) {
            return [];
        }

        $count = $item->versions->count();
        $audio = $this->versions->mainAudio($best);

        return self::segments([
            $links->resolution($best->video_resolution),
            $links->hdr($best->hdr),
            $audio === null ? null : $links->audio($audio['label'], $audio['codec'], $audio['channels']),
            FilterLinks::plain($count > 1 ? Formats::count($count, 'version') : null),
        ]);
    }

    /**
     * "31 episodes" from the show's own count, else the sum of its seasons' counts.
     */
    private function episodeCount(ItemFamily $family): ?string
    {
        $count = $family->item->leaf_count ?? ($family->children->whereNotNull('leaf_count')->isEmpty() ? null : (int) $family->children->sum('leaf_count'));

        return $count === null ? null : Formats::count($count, 'episode');
    }

    /**
     * The format of an album's tracks when they all share one ("FLAC").
     */
    private function sharedFormat(ItemFamily $family): ?string
    {
        return self::shared($family->children->map(fn (MediaItem $track): ?string => Formats::codec($track->versions->first()?->audio_codec)));
    }

    /**
     * The bit depth and sample rate of an album's tracks ("24-bit 96 kHz") when they all share both, from the
     * main audio stream of each track's first version.
     */
    private function sharedResolution(ItemFamily $family): ?string
    {
        return self::shared($family->children->map(function (MediaItem $track): ?string {
            $version = $track->versions->first();
            $stream = $version === null ? null : $this->versions->mainAudioStream($version);
            $bitDepth = Formats::bitDepth($stream?->bit_depth);
            $sampleRate = Formats::sampleRate($stream?->sampling_rate);

            return $bitDepth === null || $sampleRate === null ? null : "{$bitDepth} {$sampleRate}";
        }));
    }

    /**
     * The value every entry has, or null when they differ or have none.
     *
     * @param  Collection<int, covariant string|null>  $values
     */
    private static function shared(Collection $values): ?string
    {
        $distinct = $values->unique();

        return $distinct->count() === 1 ? $distinct->first() : null;
    }

    /**
     * TMDB, IMDb, TVDB and MusicBrainz pages for the item's external IDs. TMDB addresses seasons and episodes
     * through their show's ID and numbers; TVDB links only shows and episodes (the dereferrer kinds known to
     * work). Tracks get no MusicBrainz link: which kind of ID Plex stores for
     * them is not verified yet.
     *
     * @return list<array{label: string, url: string}>
     */
    private function links(ItemFamily $family): array
    {
        $item = $family->item;
        $ids = $item->externalIds->pluck('value', 'provider')->all();
        $showTmdb = $family->show?->externalIds->firstWhere('provider', 'tmdb')?->value;

        $tmdb = match ($item->type) {
            MediaItemType::Movie => isset($ids['tmdb']) ? "https://www.themoviedb.org/movie/{$ids['tmdb']}" : null,
            MediaItemType::Show => isset($ids['tmdb']) ? "https://www.themoviedb.org/tv/{$ids['tmdb']}" : null,
            MediaItemType::Season => $showTmdb !== null && $item->index !== null ? "https://www.themoviedb.org/tv/{$showTmdb}/season/{$item->index}" : null,
            MediaItemType::Episode => $showTmdb !== null && $item->parent_index !== null && $item->index !== null
                ? "https://www.themoviedb.org/tv/{$showTmdb}/season/{$item->parent_index}/episode/{$item->index}"
                : null,
            default => null,
        };
        $tvdbKind = match ($item->type) {
            MediaItemType::Show => 'series',
            MediaItemType::Episode => 'episode',
            default => null,
        };
        $imdb = in_array($item->type, [MediaItemType::Movie, MediaItemType::Show, MediaItemType::Episode], true);
        $musicBrainzKind = match ($item->type) {
            MediaItemType::Artist => 'artist',
            MediaItemType::Album => 'release-group',
            default => null,
        };

        $links = [
            'TMDB' => $tmdb,
            'IMDb' => $imdb && isset($ids['imdb']) ? "https://www.imdb.com/title/{$ids['imdb']}/" : null,
            'TVDB' => $tvdbKind !== null && isset($ids['tvdb']) ? "https://www.thetvdb.com/dereferrer/{$tvdbKind}/{$ids['tvdb']}" : null,
            'MusicBrainz' => $musicBrainzKind !== null && isset($ids['mbid']) ? "https://musicbrainz.org/{$musicBrainzKind}/{$ids['mbid']}" : null,
        ];

        $present = [];

        foreach ($links as $label => $url) {
            if ($url !== null) {
                $present[] = ['label' => $label, 'url' => $url];
            }
        }

        return $present;
    }

    /**
     * Up to three genres, one segment each.
     *
     * @return list<HeroText|null>
     */
    private function genres(MediaItem $item, FilterLinks $links): array
    {
        return array_map($links->genre(...), array_slice($item->tagValues(ServerItem::GENRE), 0, self::MAX_TAGS));
    }

    /**
     * Up to three values of a kind of tag no filter offers (styles, moods, countries), one segment each.
     *
     * @return list<HeroText|null>
     */
    private static function plainTags(MediaItem $item, string $kind): array
    {
        return array_map(FilterLinks::plain(...), array_slice($item->tagValues($kind), 0, self::MAX_TAGS));
    }

    /**
     * The parts that have text, each with its segments that have text.
     *
     * @param  list<list<HeroText|null>>  $parts
     * @return list<list<HeroText>>
     */
    private static function parts(array $parts): array
    {
        $present = [];

        foreach ($parts as $segments) {
            $segments = self::segments($segments);

            if ($segments !== []) {
                $present[] = $segments;
            }
        }

        return $present;
    }

    /**
     * @param  list<HeroText|null>  $segments
     * @return list<HeroText>
     */
    private static function segments(array $segments): array
    {
        return array_values(array_filter($segments, fn (?array $segment): bool => $segment !== null));
    }
}
