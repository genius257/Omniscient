<?php

namespace App\Services\ItemPage;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Models\MediaItemTag;
use App\Models\MediaVersion;
use App\Support\MediaCard;

/**
 * The hero of an item page: artwork, title and the key facts per type (`meta` first line, `meta2` muted
 * second line, `highlights` as pills), plus links to the metadata sites the item is matched on.
 *
 * @phpstan-type HeroItem array{id: int, type: string, title: string, originalTitle: string|null, summary: string|null, thumbUrl: string|null, artUrl: string|null, shape: 'poster'|'wide'|'square'|'round', meta: list<string>, meta2: list<string>, highlights: list<string>, links: list<array{label: string, url: string}>}
 */
final class HeroPresenter
{
    private const int MAX_GENRES = 3;

    public function __construct(private readonly VersionsPresenter $versions) {}

    /**
     * @return HeroItem
     */
    public function present(ItemFamily $family): array
    {
        $item = $family->item;

        return [
            'id' => $item->id,
            'type' => $item->type->value,
            'title' => $item->title,
            'originalTitle' => $this->originalTitle($item),
            'summary' => $item->summary,
            'thumbUrl' => $item->artworkUrl('thumb', 640),
            'artUrl' => $item->artworkUrl('art', 1920) ?? $family->backdropParent()?->artworkUrl('art', 1920),
            'shape' => MediaCard::shape($item->type),
            'meta' => $this->meta($family),
            'meta2' => $this->meta2($family),
            'highlights' => $this->highlights($family),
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
     * @return list<string>
     */
    private function meta(ItemFamily $family): array
    {
        $item = $family->item;

        return Formats::present(match ($item->type) {
            MediaItemType::Movie => [$this->year($item), Formats::duration($item->duration), $item->content_rating, $this->genres($item)],
            MediaItemType::Show => [$this->year($item), $item->content_rating, $this->genres($item)],
            MediaItemType::Season => [
                $family->show->title ?? $item->parent_title,
                Formats::count($family->children->count(), 'episode'),
                $this->year($item) ?? $this->year($family->children->first()),
            ],
            MediaItemType::Episode => [
                $family->show->title ?? $item->grandparent_title,
                MediaCard::episodeNumber($item->parent_index, $item->index),
                Formats::date($item->originally_available_at),
                Formats::duration($item->duration),
            ],
            MediaItemType::Artist => [$this->genres($item), Formats::count($family->children->count(), 'album')],
            MediaItemType::Album => [
                $family->artist->title ?? $item->parent_title,
                $this->year($item),
                Formats::count($family->children->count(), 'track'),
                Formats::duration((int) $family->children->sum('duration')),
            ],
            MediaItemType::Track => [
                $item->original_title ?? $family->artist->title ?? $item->grandparent_title,
                $family->album->title ?? $item->parent_title,
                Formats::clock($item->duration),
            ],
        });
    }

    /**
     * Audience rating, an album's genres (its first line names the artist instead), the studio or record
     * label, and when the item was added.
     *
     * @return list<string>
     */
    private function meta2(ItemFamily $family): array
    {
        $item = $family->item;

        return Formats::present([
            $item->audience_rating === null ? null : 'Audience rating '.number_format((float) $item->audience_rating, 1),
            $item->type === MediaItemType::Album ? $this->genres($item) : null,
            $item->studio,
            $item->plex_added_at === null ? null : 'Added '.Formats::date($item->plex_added_at),
        ]);
    }

    /**
     * @return list<string>
     */
    private function highlights(ItemFamily $family): array
    {
        $item = $family->item;

        return match ($item->type) {
            MediaItemType::Movie, MediaItemType::Episode => $this->videoHighlights($item),
            MediaItemType::Show => Formats::present([
                Formats::count($family->children->count(), 'season'),
                $this->episodeCount($family),
            ]),
            MediaItemType::Album => Formats::present([$this->sharedFormat($family)]),
            MediaItemType::Track => Formats::present([Formats::codec($item->versions->first()?->audio_codec)]),
            MediaItemType::Season, MediaItemType::Artist => [],
        };
    }

    /**
     * Resolution, HDR and main audio of the best version, and how many versions there are when more than one.
     *
     * @return list<string>
     */
    private function videoHighlights(MediaItem $item): array
    {
        $best = $this->versions->best($item->versions);

        if (! $best instanceof MediaVersion) {
            return [];
        }

        $count = $item->versions->count();

        return Formats::present([
            Formats::resolution($best->video_resolution),
            Formats::hdr($best->hdr),
            $this->versions->audioSummary($best),
            $count > 1 ? Formats::count($count, 'version') : null,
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
        $formats = $family->children
            ->map(fn (MediaItem $track): ?string => Formats::codec($track->versions->first()?->audio_codec))
            ->unique();

        return $formats->count() === 1 ? $formats->first() : null;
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

    private function year(?MediaItem $item): ?string
    {
        return $item?->year === null ? null : (string) $item->year;
    }

    /**
     * Up to three genres: "Drama, Mystery".
     */
    private function genres(MediaItem $item): ?string
    {
        $genres = $item->tags
            ->where('kind', 'genre')
            ->take(self::MAX_GENRES)
            ->map(fn (MediaItemTag $tag): string => $tag->value);

        return $genres->isEmpty() ? null : $genres->implode(', ');
    }
}
