import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    CatalogNavigationProvider,
    useCatalogNavigation,
} from '@/components/catalog/catalog-navigation';
import { CatalogResults } from '@/components/catalog/catalog-results';
import { modeKey, readStored } from '@/components/catalog/catalog-storage';
import { FilterPanel } from '@/components/catalog/filter-panel';
import { ResultsHeader } from '@/components/catalog/results-header';
import { useViewportFill } from '@/components/catalog/use-viewport-fill';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { CatalogPageProps, FacetValues } from '@/types/catalog';

/**
 * Opens the table when the user last chose it for this tab and the URL does not say otherwise. Runs once
 * per mount (a new tab remounts the page).
 */
function useRememberedMode(props: CatalogPageProps): void {
    const { navigate } = useCatalogNavigation();
    const { url } = usePage();
    const hasRun = useRef(false);
    const storageKey = modeKey(props.library?.id ?? null, props.tab.slug);

    useEffect(() => {
        if (hasRun.current) {
            return;
        }

        hasRun.current = true;

        const params = new URL(url, window.location.origin).searchParams;

        if (
            !params.has('mode') &&
            props.mode !== 'table' &&
            readStored('local', storageKey) === 'table'
        ) {
            navigate((next) => next.set('mode', 'table'), {
                replace: true,
                keepPage: true,
            });
        }
    }, [navigate, props.mode, storageKey, url]);
}

/**
 * The facet counts, kept from the last load while a filter change reloads the deferred prop, so open filter
 * lists stay mounted (with their "Find…" text and order) instead of falling back to skeletons.
 */
function useRetainedFacets(facets: FacetValues | undefined): {
    facets: FacetValues | undefined;
    isStale: boolean;
    hasFailed: boolean;
} {
    const { rescuedProps } = usePage();
    const [loaded, setLoaded] = useState(facets);

    if (facets !== undefined && facets !== loaded) {
        setLoaded(facets);
    }

    const hasFailed = rescuedProps?.includes('facets') ?? false;

    return {
        facets: facets ?? loaded,
        isStale: facets === undefined && loaded !== undefined && !hasFailed,
        hasFailed,
    };
}

function CatalogLayout(props: CatalogPageProps) {
    const rootRef = useViewportFill<HTMLDivElement>();
    const [isDrawerOpen, setDrawerOpen] = useState(false);
    const facets = useRetainedFacets(props.facets);

    useRememberedMode(props);

    const panel = (
        <FilterPanel
            library={props.library}
            tab={props.tab}
            views={props.views}
            query={props.query}
            resetHref={props.resetHref}
            filters={props.filters}
            facets={facets.facets}
            facetsStale={facets.isStale}
            facetsFailed={facets.hasFailed}
            activeFilterCount={props.activeFilterCount}
        />
    );

    return (
        <div
            ref={rootRef}
            className="flex h-[calc(100dvh-4rem)] min-h-0 min-w-0 overflow-hidden"
        >
            <aside
                aria-label="Filters"
                className="hidden w-64 shrink-0 overflow-y-auto border-r md:block"
            >
                {panel}
            </aside>

            <Sheet open={isDrawerOpen} onOpenChange={setDrawerOpen}>
                <SheetContent
                    side="left"
                    className="w-[85vw] max-w-80 gap-0 overflow-y-auto p-0 pt-8"
                    onEscapeKeyDown={(event) => {
                        // Escape in a filled person search field clears the field instead of closing the drawer.
                        const target = event.target;

                        if (
                            target instanceof HTMLInputElement &&
                            target.matches('[data-clears-on-escape]') &&
                            target.value !== ''
                        ) {
                            event.preventDefault();
                        }
                    }}
                >
                    <SheetHeader className="sr-only">
                        <SheetTitle>Filters</SheetTitle>
                        <SheetDescription>
                            Narrow down {props.tab.label}.
                        </SheetDescription>
                    </SheetHeader>
                    {panel}
                </SheetContent>
            </Sheet>

            <section
                aria-label={props.tab.label}
                className="flex min-h-0 min-w-0 flex-1 flex-col"
            >
                <ResultsHeader
                    library={props.library}
                    tabs={props.tabs}
                    tab={props.tab}
                    total={props.total}
                    tabTotal={props.tabTotal}
                    sort={props.sort}
                    order={props.order}
                    sorts={props.sorts}
                    mode={props.mode}
                    activeFilterCount={props.activeFilterCount}
                    q={props.q}
                    onOpenFilters={() => setDrawerOpen(true)}
                />
                <CatalogResults
                    library={props.library}
                    tab={props.tab}
                    items={props.items}
                    total={props.total}
                    tabTotal={props.tabTotal}
                    activeFilterCount={props.activeFilterCount}
                    mode={props.mode}
                    columns={props.columns}
                    sort={props.sort}
                    order={props.order}
                    letters={props.letters}
                    resetHref={props.resetHref}
                    q={props.q}
                />
            </section>
        </div>
    );
}

/**
 * A library tab or the search results: the filter panel on the left (a drawer on phones), the results
 * header, and the grid or table with infinite scroll. Both panes scroll on their own.
 */
export function CatalogPage(props: CatalogPageProps) {
    return (
        <CatalogNavigationProvider>
            <CatalogLayout {...props} />
        </CatalogNavigationProvider>
    );
}
