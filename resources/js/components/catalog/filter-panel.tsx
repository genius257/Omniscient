import {
    useCatalogNavigation,
    useResetFilters,
} from '@/components/catalog/catalog-navigation';
import { withPendingSelection } from '@/components/catalog/catalog-url';
import { FilterSection } from '@/components/catalog/filter-section';
import { ViewPicker } from '@/components/catalog/view-picker';
import { cn } from '@/lib/utils';
import type { CatalogPageProps } from '@/types/catalog';

type Props = Pick<
    CatalogPageProps,
    | 'library'
    | 'tab'
    | 'views'
    | 'query'
    | 'resetHref'
    | 'filters'
    | 'facets'
    | 'activeFilterCount'
> & {
    /** The facets shown belong to the previous filters while the new ones load. */
    facetsStale: boolean;
    /** The deferred facet request failed. */
    facetsFailed: boolean;
};

/**
 * The left filter panel (a drawer on phones): the saved-view picker, then one collapsible section per filter.
 */
export function FilterPanel({
    library,
    tab,
    views,
    query,
    resetHref,
    filters,
    facets,
    facetsStale,
    facetsFailed,
    activeFilterCount,
}: Props) {
    const { pendingParams } = useCatalogNavigation();
    const resetFilters = useResetFilters(library, tab.slug, resetHref);
    const shownFilters = withPendingSelection(filters, pendingParams);
    const hasPicker = library !== null && views !== null;
    const peopleScope = { type: tab.type, library: library?.id ?? null };

    return (
        <div className="flex flex-col gap-3 px-3 py-4">
            {hasPicker && (
                <ViewPicker
                    library={library}
                    tab={tab}
                    views={views}
                    query={query}
                    resetHref={resetHref}
                />
            )}

            <div
                className={cn(
                    'flex items-center justify-between gap-2 px-0.5',
                    hasPicker && 'border-t pt-3',
                )}
            >
                <h2 className="text-sm font-semibold">Filters</h2>
                {activeFilterCount > 0 && (
                    <a
                        href={resetHref}
                        onClick={(event) => {
                            if (
                                event.button !== 0 ||
                                event.metaKey ||
                                event.ctrlKey ||
                                event.shiftKey ||
                                event.altKey
                            ) {
                                return;
                            }

                            event.preventDefault();
                            resetFilters();
                        }}
                        className="text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                    >
                        Reset
                    </a>
                )}
            </div>

            {shownFilters.length === 0 ? (
                <p className="px-0.5 text-sm text-muted-foreground">
                    No filters for {tab.label}.
                </p>
            ) : (
                <div>
                    {shownFilters.map((filter) => (
                        <FilterSection
                            key={filter.key}
                            filter={filter}
                            facets={facets}
                            facetsStale={facetsStale}
                            facetsFailed={facetsFailed}
                            libraryType={library?.type ?? null}
                            peopleScope={peopleScope}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}
