import { Link } from '@inertiajs/react';
import {
    ArrowDownWideNarrow,
    ArrowUpNarrowWide,
    LayoutGrid,
    SlidersHorizontal,
    Table2,
} from 'lucide-react';
import { useCatalogNavigation } from '@/components/catalog/catalog-navigation';
import { modeKey, storeValue } from '@/components/catalog/catalog-storage';
import { SearchField } from '@/components/catalog/search-field';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { CatalogPageProps } from '@/types/catalog';

const numberFormat = new Intl.NumberFormat();

type Props = Pick<
    CatalogPageProps,
    | 'library'
    | 'tabs'
    | 'tab'
    | 'total'
    | 'tabTotal'
    | 'sort'
    | 'order'
    | 'sorts'
    | 'mode'
    | 'activeFilterCount'
    | 'q'
> & {
    onOpenFilters: () => void;
};

/**
 * Above the results: the search field (search page), the tab bar, the tab label with its count, sort, order,
 * grid/table and, on phones, the button that opens the filter drawer.
 */
export function ResultsHeader({
    library,
    tabs,
    tab,
    total,
    tabTotal,
    sort,
    order,
    sorts,
    mode,
    activeFilterCount,
    q,
    onOpenFilters,
}: Props) {
    const { navigate, pendingParams } = useCatalogNavigation();
    const isSearch = q !== undefined;
    const shownSort = pendingParams?.get('sort') ?? sort;
    const shownMode = pendingParams
        ? pendingParams.get('mode') === 'table'
            ? 'table'
            : 'grid'
        : mode;
    const hasSort = sorts.length > 0;

    const changeMode = (next: string) => {
        if (next !== 'grid' && next !== 'table') {
            return;
        }

        storeValue('local', modeKey(library?.id ?? null, tab.slug), next);
        navigate((params) => {
            if (next === 'table') {
                params.set('mode', 'table');
            } else {
                params.delete('mode');
            }
        });
    };

    return (
        <header className="flex shrink-0 flex-col gap-3 border-b px-4 pt-3 pb-3">
            {isSearch && <SearchField q={q} tabSlug={tab.slug} />}

            {tabs.length > 1 && (
                <nav
                    aria-label={library ? `${library.title} tabs` : 'Kinds'}
                    className="-mx-1 flex gap-1 overflow-x-auto"
                >
                    {tabs.map((item) => (
                        <Link
                            key={item.slug}
                            href={item.href}
                            aria-current={item.active ? 'page' : undefined}
                            className={cn(
                                'flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1 text-sm font-medium whitespace-nowrap transition-colors',
                                item.active
                                    ? 'bg-accent text-accent-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {item.label}
                            {item.count !== undefined && (
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {numberFormat.format(item.count)}
                                </span>
                            )}
                        </Link>
                    ))}
                </nav>
            )}

            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div className="flex min-w-0 items-baseline gap-2">
                    <h1 className="truncate text-base font-semibold">
                        {tab.label}
                    </h1>
                    {!(isSearch && q.trim() === '') && (
                        <span className="shrink-0 text-sm text-muted-foreground tabular-nums">
                            {activeFilterCount > 0
                                ? `${numberFormat.format(total)} of ${numberFormat.format(tabTotal)}`
                                : numberFormat.format(total)}
                        </span>
                    )}
                </div>

                <div className="flex w-full flex-wrap items-center gap-2 md:ml-auto md:w-auto">
                    <Button
                        variant="outline"
                        size="sm"
                        className="md:hidden"
                        onClick={onOpenFilters}
                    >
                        <SlidersHorizontal />
                        Filters
                        {activeFilterCount > 0 && (
                            <span className="rounded-full bg-foreground px-1.5 text-[11px] leading-[18px] font-semibold text-background tabular-nums">
                                <span className="sr-only">active: </span>
                                {activeFilterCount}
                            </span>
                        )}
                    </Button>

                    {hasSort && (
                        <div className="flex items-center gap-1">
                            <Select
                                value={shownSort}
                                onValueChange={(value) =>
                                    navigate((params) => {
                                        params.set('sort', value);
                                        params.delete('order');
                                    })
                                }
                            >
                                <SelectTrigger
                                    size="sm"
                                    className="min-w-32"
                                    aria-label="Sort by"
                                >
                                    <SelectValue placeholder="Sort" />
                                </SelectTrigger>
                                <SelectContent align="end">
                                    {sorts.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        className="size-8"
                                        aria-label={
                                            order === 'asc'
                                                ? 'Ascending order; switch to descending'
                                                : 'Descending order; switch to ascending'
                                        }
                                        onClick={() =>
                                            navigate((params) =>
                                                params.set(
                                                    'order',
                                                    order === 'asc'
                                                        ? 'desc'
                                                        : 'asc',
                                                ),
                                            )
                                        }
                                    >
                                        {order === 'asc' ? (
                                            <ArrowUpNarrowWide />
                                        ) : (
                                            <ArrowDownWideNarrow />
                                        )}
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    {order === 'asc'
                                        ? 'Ascending'
                                        : 'Descending'}
                                </TooltipContent>
                            </Tooltip>
                        </div>
                    )}

                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="sm"
                        value={shownMode}
                        onValueChange={changeMode}
                        aria-label="Layout"
                    >
                        <ToggleGroupItem value="grid" aria-label="Grid">
                            <LayoutGrid />
                            <span className="hidden lg:inline">Grid</span>
                        </ToggleGroupItem>
                        <ToggleGroupItem value="table" aria-label="Table">
                            <Table2 />
                            <span className="hidden lg:inline">Table</span>
                        </ToggleGroupItem>
                    </ToggleGroup>
                </div>
            </div>
        </header>
    );
}
