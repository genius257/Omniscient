/**
 * Kinds of indexed item; the values match the backend's `MediaItemType`.
 */
export type MediaItemType =
    | 'movie'
    | 'show'
    | 'season'
    | 'episode'
    | 'artist'
    | 'album'
    | 'track';

/**
 * How an item's picture is framed: posters 2:3 (movies, shows, seasons), wide 16:9 (episode stills), square
 * (albums, tracks) and round (artists).
 */
export type ArtworkShape = 'poster' | 'wide' | 'square' | 'round';

/**
 * The card every catalog list shows for an item (backend `App\Support\MediaCard`): library grids, item-page
 * child grids, search results and the search palette.
 */
export type MediaCard = {
    id: number;
    type: MediaItemType;
    title: string;
    /** Muted second line: the year, "Show · S01E05", "Artist · 2019", "Artist · Album" or "12 episodes". */
    subtitle: string | null;
    /** The item page. */
    href: string;
    /** Poster through Omniscient's artwork cache, or null when the server has none. */
    thumbUrl: string | null;
    shape: ArtworkShape;
};
