import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    readOpenSections,
    rememberOpenSection,
} from '@/components/catalog/catalog-storage';
import { selectedCount } from '@/components/catalog/catalog-url';
import {
    DateRangeFilter,
    OptionsFilter,
    RangeFilter,
    ToggleFilter,
} from '@/components/catalog/filter-controls';
import { PeopleFilter } from '@/components/catalog/people-filter';
import type { PeopleSearchScope } from '@/components/catalog/people-filter';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import type {
    FacetValues,
    FilterDefinition,
    OptionsFacet,
    RangeFacet,
    ToggleFacet,
} from '@/types/catalog';

type Facet = FacetValues[string] | undefined;

function optionsFacet(facet: Facet): OptionsFacet | undefined {
    return facet !== undefined && 'options' in facet ? facet : undefined;
}

function rangeFacet(facet: Facet): RangeFacet | undefined {
    return facet !== undefined && 'min' in facet ? facet : undefined;
}

function toggleFacet(facet: Facet): ToggleFacet | undefined {
    return facet !== undefined && 'count' in facet ? facet : undefined;
}

function FilterControl({
    filter,
    facets,
    peopleScope,
}: {
    filter: FilterDefinition;
    facets: FacetValues | undefined;
    peopleScope: PeopleSearchScope;
}) {
    const facet = facets?.[filter.key];

    switch (filter.kind) {
        case 'options':
            return (
                <OptionsFilter filter={filter} facet={optionsFacet(facet)} />
            );
        case 'range':
            return <RangeFilter filter={filter} facet={rangeFacet(facet)} />;
        case 'date-range':
            return <DateRangeFilter filter={filter} />;
        case 'toggle':
            return <ToggleFilter filter={filter} facet={toggleFacet(facet)} />;
        case 'people':
            return <PeopleFilter filter={filter} scope={peopleScope} />;
    }
}

function SkeletonRows() {
    return (
        <div className="grid gap-2.5 px-1 py-1" aria-hidden>
            {['w-3/4', 'w-1/2', 'w-2/3', 'w-2/5'].map((width) => (
                <div key={width} className="flex items-center gap-2">
                    <Skeleton className="size-4 rounded-[4px]" />
                    <Skeleton className={`h-3 ${width}`} />
                    <Skeleton className="ml-auto h-3 w-6" />
                </div>
            ))}
        </div>
    );
}

type Props = {
    filter: FilterDefinition;
    /** The facet values, or undefined before the deferred prop first loads. */
    facets: FacetValues | undefined;
    /** The counts belong to the previous filters while the new ones load. */
    facetsStale: boolean;
    /** The deferred facet request failed. */
    facetsFailed: boolean;
    /** Open sections are remembered per library type. */
    libraryType: string | null;
    /** Where person filters search for people. */
    peopleScope: PeopleSearchScope;
};

/**
 * One filter as a collapsible section with a badge counting its selected values. Sections with an active
 * filter start open; otherwise the last open/closed choice for this library type counts. Until the facets
 * first load, open sections show skeleton rows; after a filter change the previous counts stay (dimmed) so
 * an open list keeps its place, "Find…" text and "Show all" state.
 */
export function FilterSection({
    filter,
    facets,
    facetsStale,
    facetsFailed,
    libraryType,
    peopleScope,
}: Props) {
    const count = selectedCount(filter);
    const [isOpen, setOpen] = useState(
        () => count > 0 || readOpenSections(libraryType)[filter.key] === true,
    );
    const needsFacets =
        filter.kind !== 'date-range' && filter.kind !== 'people';

    const changeOpen = (open: boolean) => {
        setOpen(open);
        rememberOpenSection(libraryType, filter.key, open);
    };

    let content = (
        <FilterControl
            filter={filter}
            facets={facets}
            peopleScope={peopleScope}
        />
    );

    if (needsFacets && facets === undefined) {
        content = facetsFailed ? (
            <div className="grid gap-1.5">
                <p className="px-1 text-xs text-muted-foreground">
                    Counts could not be loaded.
                </p>
                {content}
            </div>
        ) : (
            <SkeletonRows />
        );
    }

    return (
        <Collapsible
            open={isOpen}
            onOpenChange={changeOpen}
            className="border-b border-border/60"
        >
            <CollapsibleTrigger className="group flex w-full items-center gap-1.5 rounded-sm px-0.5 py-2.5 text-left text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring">
                <ChevronRight
                    className="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-90"
                    aria-hidden
                />
                <span className="min-w-0 flex-1 truncate">{filter.label}</span>
                {count > 0 && (
                    <span className="rounded-full bg-foreground px-1.5 text-[11px] leading-[18px] font-semibold text-background tabular-nums">
                        <span className="sr-only">Selected: </span>
                        {count}
                    </span>
                )}
            </CollapsibleTrigger>
            <CollapsibleContent
                aria-busy={needsFacets && facetsStale}
                className={cn(
                    'pb-3',
                    needsFacets &&
                        facetsStale &&
                        '[&_[data-facet-count]]:opacity-40',
                )}
            >
                {content}
            </CollapsibleContent>
        </Collapsible>
    );
}
