import { InfiniteScroll, Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useRef } from 'react';
import { Artwork } from '@/components/media/artwork';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { CatalogItem, TableColumn } from '@/types/catalog';

type Props = {
    items: CatalogItem[];
    columns: TableColumn[];
    sort: string;
    order: 'asc' | 'desc';
    /** A header click: sort by the column's value, or flip the order when it is the current sort. */
    onSort: (sort: string) => void;
};

/**
 * Columns that hold names. With the first column they share the width the other columns leave (the first
 * gets half, the others a quarter each; the shares add up to at most 100%, as browsers drop later column
 * shares beyond that) and truncate their text, down to a minimum width.
 */
const NAME_COLUMNS = new Set(['title', 'show', 'artist', 'album']);

function HeaderCell({
    column,
    sort,
    order,
    onSort,
}: {
    column: TableColumn;
    sort: string;
    order: 'asc' | 'desc';
    onSort: (sort: string) => void;
}) {
    const columnSort = column.sort;
    const isActive = columnSort !== null && columnSort === sort;
    let Icon = ArrowUpDown;

    if (isActive) {
        Icon = order === 'asc' ? ArrowUp : ArrowDown;
    }

    return (
        <th
            scope="col"
            aria-sort={
                isActive
                    ? order === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : undefined
            }
            className={cn(
                'sticky top-0 z-10 border-b bg-background px-3 py-2 text-xs font-medium whitespace-nowrap text-muted-foreground',
                column.align === 'end' ? 'text-right' : 'text-left',
            )}
        >
            {columnSort === null ? (
                column.label
            ) : (
                <button
                    type="button"
                    onClick={() => onSort(columnSort)}
                    className={cn(
                        'group inline-flex items-center gap-1 rounded-sm outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring',
                        column.align === 'end' && 'flex-row-reverse',
                        isActive && 'text-foreground',
                    )}
                >
                    {column.label}
                    <Icon
                        className={cn(
                            'size-3.5',
                            !isActive &&
                                'opacity-0 group-hover:opacity-60 group-focus-visible:opacity-60',
                        )}
                        aria-hidden
                    />
                </button>
            )}
        </th>
    );
}

function LoadingRow({ colSpan, label }: { colSpan: number; label: string }) {
    return (
        <tbody>
            <tr>
                <td
                    colSpan={colSpan}
                    className="px-3 py-3 text-sm text-muted-foreground"
                >
                    <span className="sticky left-3 inline-flex items-center gap-2">
                        <Spinner />
                        {label}
                    </span>
                </td>
            </tr>
        </tbody>
    );
}

function TitleCell({ item, value }: { item: CatalogItem; value: string }) {
    return (
        <Link
            href={item.href}
            className="flex items-center gap-3 rounded-sm font-medium outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
        >
            <div className="w-8 shrink-0">
                <Artwork
                    src={item.thumbUrl}
                    alt=""
                    shape={item.shape}
                    type={item.type}
                    className={cn(item.shape !== 'round' && 'rounded-sm')}
                />
            </div>
            <span className="truncate" title={value}>
                {value}
            </span>
        </Link>
    );
}

function CellValue({
    item,
    column,
    value,
    isTitle,
}: {
    item: CatalogItem;
    column: TableColumn;
    value: string | null;
    isTitle: boolean;
}) {
    if (isTitle) {
        return <TitleCell item={item} value={value ?? item.title} />;
    }

    if (value === null) {
        return <span className="text-muted-foreground/60">–</span>;
    }

    if (column.align === 'end') {
        return value;
    }

    return (
        <span className="block truncate" title={value}>
            {value}
        </span>
    );
}

function ItemRow({
    item,
    columns,
}: {
    item: CatalogItem;
    columns: TableColumn[];
}) {
    return (
        <tr data-letter={item.letter} className="hover:bg-muted/40">
            {columns.map((column, index) => {
                const value = item.cells[column.key] ?? null;

                return (
                    <td
                        key={column.key}
                        className={cn(
                            'border-b border-border/60 px-3 py-1.5 whitespace-nowrap',
                            column.align === 'end' && 'text-right tabular-nums',
                            index === 0 && 'w-1/2 max-w-0 min-w-48',
                            index > 0 &&
                                NAME_COLUMNS.has(column.key) &&
                                'w-1/4 max-w-0 min-w-32',
                        )}
                    >
                        <CellValue
                            item={item}
                            column={column}
                            value={value}
                            isTitle={index === 0}
                        />
                    </td>
                );
            })}
        </tr>
    );
}

/**
 * The sortable table with infinite scroll. It sits in a box that scrolls both ways, so the header row stays
 * on top. The first column links to the item and takes the width the other columns leave, truncating its
 * text; long text in other columns truncates too. Only when the pane is narrower than the columns' minimum
 * widths does the table scroll sideways, without moving the page.
 */
export function CatalogTable({ items, columns, sort, order, onSort }: Props) {
    const startRef = useRef<HTMLDivElement>(null);
    const rowsRef = useRef<HTMLTableSectionElement>(null);
    const endRef = useRef<HTMLDivElement>(null);

    return (
        <InfiniteScroll
            data="items"
            buffer={800}
            startElement={startRef}
            itemsElement={rowsRef}
            endElement={endRef}
            className="w-min min-w-full"
        >
            {({ loadingPrevious, loadingNext }) => (
                <>
                    <div ref={startRef} />
                    <table className="w-full border-separate border-spacing-0 text-sm">
                        <thead>
                            <tr>
                                {columns.map((column) => (
                                    <HeaderCell
                                        key={column.key}
                                        column={column}
                                        sort={sort}
                                        order={order}
                                        onSort={onSort}
                                    />
                                ))}
                            </tr>
                        </thead>
                        {loadingPrevious && (
                            <LoadingRow
                                colSpan={columns.length}
                                label="Loading…"
                            />
                        )}
                        <tbody ref={rowsRef}>
                            {items.map((item) => (
                                <ItemRow
                                    key={item.id}
                                    item={item}
                                    columns={columns}
                                />
                            ))}
                        </tbody>
                        {loadingNext && (
                            <LoadingRow
                                colSpan={columns.length}
                                label="Loading more…"
                            />
                        )}
                    </table>
                    <div ref={endRef} />
                </>
            )}
        </InfiniteScroll>
    );
}
