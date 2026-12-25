import type { MediaCard, MediaItemType } from '@/types/media';

/**
 * The kinds of item the search palette groups its matches by (no seasons).
 */
export type SearchGroupType = Exclude<MediaItemType, 'season'>;

/**
 * One kind of match in the search palette, e.g. the movies whose title contains the query.
 */
export type SearchGroup = {
    type: SearchGroupType;
    /** "Movies", "Shows", ... */
    label: string;
    /** All matches of this kind, not only the ones in `items`. */
    total: number;
    /** The search results page on this kind's tab. */
    href: string;
    /** At most 5 (3 for episodes and tracks). */
    items: MediaCard[];
};

/**
 * `GET search/suggest?q=`: the search palette's matches for a query.
 */
export type SearchSuggestions = {
    /** The trimmed query these matches belong to. */
    query: string;
    /** Only kinds with matches, in a fixed order (movies, shows, episodes, artists, albums, tracks). */
    groups: SearchGroup[];
};
