import type { MediaCard, MediaItemType } from '@/types/media';

/**
 * A tab of a library page (one per item level: TV [Shows] [Episodes], Music [Artists] [Albums] [Tracks]) or of
 * the search results page (one per item type).
 */
export type CatalogTab = {
    slug: string;
    label: string;
    href: string;
    active: boolean;
    /** Matches in this tab; only on the search page. */
    count?: number;
};

export type SortOption = {
    value: string;
    label: string;
};

/**
 * A filter with a list of values (genre, resolution, ...). URL: `key[]=value`.
 */
export type OptionsFilterDefinition = {
    key: string;
    label: string;
    kind: 'options';
    selected: string[];
    /** Long lists (genres, languages, artists) get a "Find…" field. */
    searchable: boolean;
};

/**
 * A numeric range (year, file size, bitrate). URL: `key_min`, `key_max`.
 */
export type RangeFilterDefinition = {
    key: string;
    label: string;
    kind: 'range';
    unit: string | null;
    step: number;
    selectedMin: number | null;
    selectedMax: number | null;
};

/**
 * A date range (added). URL: `key_from`, `key_to` as `YYYY-MM-DD`.
 */
export type DateRangeFilterDefinition = {
    key: string;
    label: string;
    kind: 'date-range';
    selectedFrom: string | null;
    selectedTo: string | null;
};

/**
 * A yes/no filter (lossless). URL: `key=1`.
 */
export type ToggleFilterDefinition = {
    key: string;
    label: string;
    kind: 'toggle';
    selected: boolean;
};

/**
 * A person filter (actor, director, writer). URL: `key[]=Name`; every picked person must be in the item.
 * People are found by searching; there is no option list and no facet.
 */
export type PeopleFilterDefinition = {
    key: string; // 'actor' | 'director' | 'writer'
    label: string; // 'Actor' | 'Director' | 'Writer'
    kind: 'people';
    selected: string[];
};

export type FilterDefinition =
    | OptionsFilterDefinition
    | RangeFilterDefinition
    | DateRangeFilterDefinition
    | ToggleFilterDefinition
    | PeopleFilterDefinition;

/**
 * A match of the people search (`people.suggest`): the name and how many items of the tab's type it is in.
 */
export type PersonSuggestion = {
    name: string;
    count: number;
};

/**
 * The `people.suggest` answer: at most 8 people, best first.
 */
export type PeopleSuggestions = {
    people: PersonSuggestion[];
};

export type FacetOption = {
    value: string;
    label: string;
    count: number;
    /** A special option ("Unknown language", "No audio") shown above the others, never folded away. */
    pinned?: true;
};

export type OptionsFacet = { options: FacetOption[] };

export type RangeFacet = { min: number | null; max: number | null };

export type ToggleFacet = { count: number };

/**
 * The deferred facet values keyed by filter key: option lists with counts, range bounds, toggle counts.
 */
export type FacetValues = Record<
    string,
    OptionsFacet | RangeFacet | ToggleFacet
>;

export type TableColumn = {
    key: string;
    label: string;
    /** The sort value a click on the header applies, or null when the column is not sortable. */
    sort: string | null;
    align: 'start' | 'end';
};

export type CatalogItem = MediaCard & {
    /** `#` or A-Z: the initial of the sort title, for the A-Z strip. */
    letter: string;
    /** Table cells keyed by column key, already formatted. */
    cells: Record<string, string | null>;
};

export type CatalogLibrary = {
    id: number;
    title: string;
    type: 'movie' | 'show' | 'music';
};

export type CatalogTabSummary = {
    slug: string;
    type: MediaItemType;
    label: string;
};

export type SavedViewSummary = {
    id: number;
    name: string;
    /** The canonical query the view applies (no leading `?`). */
    query: string;
};

export type LetterJump = {
    letter: string;
    /** The page holding the first item with this initial, or null when no item has it. */
    page: number | null;
};

/**
 * Props of `library/show` (and, with `q`, `search/index`).
 */
export type CatalogPageProps = {
    /** Null on the search page. */
    library: CatalogLibrary | null;
    /** One tab for movie libraries: no tab bar then. */
    tabs: CatalogTab[];
    tab: CatalogTabSummary;
    /** An `Inertia::scroll()` prop: the loaded pages' items. */
    items: { data: CatalogItem[] };
    /** Items matching the filters. */
    total: number;
    /** All items in the tab. */
    tabTotal: number;
    sort: string;
    order: 'asc' | 'desc';
    sorts: SortOption[];
    mode: 'grid' | 'table';
    columns: TableColumn[];
    /** Structure and selected values, available at once. */
    filters: FilterDefinition[];
    activeFilterCount: number;
    /** Deferred. */
    facets?: FacetValues;
    /** Only when sorted by title. */
    letters: LetterJump[] | null;
    /** Canonical query of the current filters, sort and mode, without page. */
    query: string;
    resetHref: string;
    /** Null for guests and on the search page. */
    views: SavedViewSummary[] | null;
    /** Search page only. */
    q?: string;
};

export type SearchPageProps = CatalogPageProps & { q: string };
