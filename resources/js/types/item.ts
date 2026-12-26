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
 * One file of a version; a version has several when the server splits it into parts.
 */
export type ItemFile = {
    path: string;
    /** "58.9 GB"; null when the server reports no size. */
    size: string | null;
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
    files: ItemFile[] | null;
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
    /** "FLAC 24/96 · 2,911 kb/s", "MP3 · 320 kb/s". */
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
 * A piece of hero text (a year, a genre, a pill, a person). With `href` it opens the item's library tab
 * filtered by this value.
 */
export type HeroText = {
    label: string;
    href: string | null;
    /** "Movies in 1080p"; null when `href` is null. */
    tooltip: string | null;
};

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
    /** First hero line: parts joined with " · ", the segments of one part (genres) with ", ". */
    meta: HeroText[][];
    /** Second hero line, muted; joined like `meta`. */
    meta2: HeroText[][];
    /** Pills: "4K", "Dolby Vision", "TrueHD Atmos 7.1", "2 versions". */
    highlights: HeroText[];
    /** TMDB, IMDb, TVDB, MusicBrainz. */
    links: { label: string; url: string }[];
};

/**
 * One row of a fact card: a label and its values, joined with ", ".
 */
export type FactRow = {
    /** "Release type", "Sample rate". */
    label: string;
    /** "EP", "Live"; values with an `href` open the library tab filtered by them. */
    values: HeroText[];
};

/**
 * A card of facts under a track's hero ("Tags", "Audio"); only rows with values are sent.
 */
export type FactCard = {
    title: string;
    rows: FactRow[];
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

/**
 * A cast member; with `href` the entry opens the library tab filtered by this person.
 */
export type CastMember = {
    name: string;
    role: string | null;
    initials: string;
    /** The person's photo from Omniscient's artwork cache; null when the server has none. */
    photoUrl: string | null;
    href: string | null;
    tooltip: string | null;
};

/**
 * A crew member (director, writer, ...); with `href` like `CastMember`.
 */
export type CrewMember = {
    name: string;
    job: string;
    initials: string;
    /** Like `CastMember.photoUrl`. */
    photoUrl: string | null;
    href: string | null;
    tooltip: string | null;
};

/**
 * A folder that holds the files of a show's, season's, artist's or album's episodes or tracks.
 */
export type ItemFolder = {
    path: string;
    fileCount: number;
    /** "284 GB"; null when no file size is known. */
    size: string | null;
};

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
    /** A track's "Tags" and "Audio" cards (those with rows); empty for other item types. */
    cards: FactCard[];
    /** Empty for shows, seasons, artists and albums. */
    versions: ItemVersion[];
    children: ItemChildren | null;
    people: {
        cast: CastMember[];
        crew: CrewMember[];
    };
    canSeeFiles: boolean;
    /** Admins only; null for other viewers and for item types other than show, season, artist and album. */
    folders: ItemFolder[] | null;
};
