import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { CatalogGrid } from '@/components/catalog/catalog-grid';
import {
    useCatalogNavigation,
    useResetFilters,
} from '@/components/catalog/catalog-navigation';
import { CatalogTable } from '@/components/catalog/catalog-table';
import { LetterStrip } from '@/components/catalog/letter-strip';
import { Button } from '@/components/ui/button';
import type { CatalogPageProps, LetterJump } from '@/types/catalog';

type Props = Pick<
    CatalogPageProps,
    | 'library'
    | 'tab'
    | 'items'
    | 'total'
    | 'tabTotal'
    | 'activeFilterCount'
    | 'mode'
    | 'columns'
    | 'sort'
    | 'order'
    | 'letters'
    | 'resetHref'
    | 'q'
>;

/** Room above a grid tile scrolled to by the A-Z strip. */
const gridScrollMargin = 16;

function letterSelector(letter: string): string {
    return `[data-letter="${CSS.escape(letter)}"]`;
}

function EmptyState({ children }: { children: ReactNode }) {
    return (
        <div className="flex flex-col items-center gap-3 px-4 py-16 text-center text-sm text-muted-foreground">
            {children}
        </div>
    );
}

/**
 * The results below the header: the poster grid or the table in a box that scrolls on its own, the A-Z strip
 * beside it, or an empty state.
 */
export function CatalogResults({
    library,
    tab,
    items,
    total,
    tabTotal,
    activeFilterCount,
    mode,
    columns,
    sort,
    order,
    letters,
    resetHref,
    q,
}: Props) {
    const { generation, navigate } = useCatalogNavigation();
    const resetFilters = useResetFilters(library, tab.slug, resetHref);
    const scrollBox = useRef<HTMLDivElement>(null);
    const pendingLetter = useRef<string | null>(null);

    /**
     * Scrolls the first loaded item with this initial to the top, below the table's sticky header row.
     * "short" means the item sits so close to the end of the loaded items that the box could not scroll it
     * all the way up; the next page loads because the box is now at its end.
     */
    const scrollToLetter = (letter: string): 'done' | 'missing' | 'short' => {
        const box = scrollBox.current;
        const target = box?.querySelector<HTMLElement>(letterSelector(letter));

        if (!box || !target) {
            return 'missing';
        }

        const stickyHeader = box.querySelector('thead');
        const margin =
            stickyHeader === null
                ? gridScrollMargin
                : stickyHeader.getBoundingClientRect().height;

        target.style.scrollMarginTop = `${margin}px`;
        target.scrollIntoView({ block: 'start', inline: 'nearest' });

        const offset =
            target.getBoundingClientRect().top -
            box.getBoundingClientRect().top;

        return offset > margin + 1 ? 'short' : 'done';
    };

    /** The person scrolls on their own: a jump still waiting for items no longer applies. */
    const cancelPendingJump = () => {
        pendingLetter.current = null;
    };

    const jumpToLetter = (entry: LetterJump) => {
        const page = entry.page;

        if (page === null) {
            return;
        }

        // InfiniteScroll tags each item with the page it came from; the first one is the first page loaded.
        const firstLoaded = scrollBox.current?.querySelector<HTMLElement>(
            '[data-infinite-scroll-page]',
        );
        const firstLoadedPage = Number(firstLoaded?.dataset.infiniteScrollPage);
        const holdsFirstMatch =
            Number.isNaN(firstLoadedPage) || firstLoadedPage <= page;

        if (holdsFirstMatch) {
            const result = scrollToLetter(entry.letter);

            if (result === 'short') {
                pendingLetter.current = entry.letter;
            }

            if (result !== 'missing') {
                return;
            }
        }

        // Load the page with the first match; scrolling up then loads the pages before it.
        pendingLetter.current = entry.letter;
        navigate((params) => params.set('page', String(page)));
    };

    // After a jump visit's results have rendered, scroll to the letter. When it could not reach the top yet,
    // try again once more items have loaded below it. Wait two frames: after loading a page, Inertia puts the
    // scroll region back where it was in the frame after rendering, which would undo an earlier scroll.
    const loadedCount = items.data.length;

    useEffect(() => {
        if (pendingLetter.current === null) {
            return;
        }

        let frame = requestAnimationFrame(() => {
            frame = requestAnimationFrame(() => {
                const letter = pendingLetter.current;

                if (letter !== null) {
                    pendingLetter.current =
                        scrollToLetter(letter) === 'short' ? letter : null;
                }
            });
        });

        return () => cancelAnimationFrame(frame);
    }, [generation, loadedCount]);

    const sortBy = (value: string) =>
        navigate((params) => {
            if (value === sort) {
                params.set('order', order === 'asc' ? 'desc' : 'asc');
            } else {
                params.set('sort', value);
                params.delete('order');
            }
        });

    let content: ReactNode;

    if (q !== undefined && q.trim() === '') {
        content = (
            <EmptyState>
                <p>Type something to search.</p>
            </EmptyState>
        );
    } else if (total === 0 && activeFilterCount > 0) {
        content = (
            <EmptyState>
                <p>No items match these filters.</p>
                <Button variant="outline" size="sm" onClick={resetFilters}>
                    Reset filters
                </Button>
            </EmptyState>
        );
    } else if (total === 0 && q !== undefined) {
        content = (
            <EmptyState>
                <p>Nothing matches “{q}”.</p>
            </EmptyState>
        );
    } else if (total === 0) {
        content = (
            <EmptyState>
                <p>Nothing here yet.</p>
                {tabTotal === 0 && <p>The first sync may still be running.</p>}
            </EmptyState>
        );
    } else if (mode === 'table') {
        content = (
            <CatalogTable
                key={generation}
                items={items.data}
                columns={columns}
                sort={sort}
                order={order}
                onSort={sortBy}
            />
        );
    } else {
        content = (
            <CatalogGrid
                key={generation}
                items={items.data}
                tabType={tab.type}
            />
        );
    }

    return (
        <div className="flex min-h-0 min-w-0 flex-1">
            <div
                ref={scrollBox}
                scroll-region=""
                onWheel={cancelPendingJump}
                onTouchMove={cancelPendingJump}
                onKeyDown={cancelPendingJump}
                onPointerDown={cancelPendingJump}
                className={
                    mode === 'table' && total > 0
                        ? 'min-h-0 min-w-0 flex-1 overflow-auto pb-4'
                        : 'min-h-0 min-w-0 flex-1 overflow-auto p-4'
                }
            >
                {content}
            </div>
            {letters !== null && total > 0 && (
                <LetterStrip letters={letters} onJump={jumpToLetter} />
            )}
        </div>
    );
}
