import type { ArtworkShape, MediaCard, MediaItemType } from '@/types/media';

/**
 * One stream of a version in the media info table.
 */
export type StreamRow = {
    kind: 'video' | 'audio' | 'subtitle';
    /** "Video", "Audio", "Subtitles". */
    label: string;
    /** "HEVC Main 10", "TrueHD Atmos", "SRT". */
    codec: string;
    /** "3840×1606 · Dolby Vision, HDR10 · 23.976 fps · 61.2 Mb/s", "7.1 · 640 kb/s". */
    details: string | null;
    /** "English". */
    language: string | null;
    /** In order: "default", "forced", "SDH", "commentary", "external". */
    flags: string[];
};

/**
 * A file the server holds for a movie, episode or track (Plex "version"), with its streams.
 */
export type ItemVersion = {
    id: number;
    /** 1..n. */
    number: number;
    /** "4K · MKV · 58.9 GB". */
    label: string;
    streams: StreamRow[];
    /** The file paths; null unless the viewer is an admin. */
    files: { path: string; size: string | null }[] | null;
};

/**
 * One episode of a season page.
 */
export type EpisodeRow = {
    id: number;
    href: string;
    /** "E05". */
    number: string;
    title: string;
    summary: string | null;
    aired: string | null;
    duration: string | null;
    thumbUrl: string | null;
    highlights: string[];
};

/**
 * One track of an album page.
 */
export type TrackRow = {
    id: number;
    href: string;
    number: number | null;
    title: string;
    /** The track artist, only when it differs from the album's. */
    artist: string | null;
    duration: string | null;
    format: string | null;
};

/**
 * One disc of an album; `number` is null when the album has a single disc.
 */
export type TrackDisc = {
    number: number | null;
    tracks: TrackRow[];
};

/**
 * The items one level down: seasons and albums as a poster grid, a season's episodes as rows, an album's
 * tracks as a table per disc.
 */
export type ItemChildren =
    | { layout: 'grid'; title: string; items: MediaCard[] }
    | { layout: 'episodes'; title: string; items: EpisodeRow[] }
    | { layout: 'tracks'; title: string; discs: TrackDisc[] };

/**
 * The item shown in the page hero.
 */
export type ItemDetails = {
    id: number;
    type: MediaItemType;
    title: string;
    originalTitle: string | null;
    summary: string | null;
    /** 640 wide. */
    thumbUrl: string | null;
    /** 1920 wide backdrop (falls back to the show's / artist's). */
    artUrl: string | null;
    shape: ArtworkShape;
    /** First hero line, joined with " · ". */
    meta: string[];
    /** Second hero line, muted. */
    meta2: string[];
    /** Pills: "4K", "Dolby Vision", "TrueHD Atmos 7.1", "2 versions". */
    highlights: string[];
    /** TMDB, IMDb, TVDB, MusicBrainz. */
    links: { label: string; url: string }[];
};

/**
 * Another copy of the same title on a linked server (SPEC Q12 "available on"), or this page's own copy.
 */
export type ItemCopy = {
    itemId: number;
    href: string;
    serverName: string;
    libraryTitle: string;
    current: boolean;
};

export type CastMember = {
    name: string;
    role: string | null;
    initials: string;
};

export type CrewMember = { name: string; job: string; initials: string };

/**
 * Props of the `items/show` page.
 */
export type ItemPageProps = {
    item: ItemDetails;
    library: { id: number; title: string; href: string };
    /** Library ... item (last = this page). */
    breadcrumbs: { title: string; href: string }[];
    /** Empty when there is only one copy. */
    availableOn: ItemCopy[];
    /** Empty for shows, seasons, artists and albums. */
    versions: ItemVersion[];
    children: ItemChildren | null;
    people: {
        cast: CastMember[];
        crew: CrewMember[];
    };
    canSeeFiles: boolean;
};
