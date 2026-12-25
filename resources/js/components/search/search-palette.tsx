import { Link, router, useHttp } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronRight, Search } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type {
    KeyboardEvent as ReactKeyboardEvent,
    MouseEvent as ReactMouseEvent,
} from 'react';
import { Artwork } from '@/components/media/artwork';
import { KeyHint } from '@/components/search/key-hint';
import {
    Dialog,
    DialogOverlay,
    DialogPortal,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { search } from '@/routes';
import { suggest } from '@/routes/search';
import type { ArtworkShape, MediaCard } from '@/types/media';
import type { SearchSuggestions } from '@/types/search';

const minimumQueryLength = 2;
const debounceMs = 150;

/**
 * Thumbnails are 40 px tall (user-tuned): 27×40 posters, 71×40 stills, 40×40 covers and portraits.
 */
const thumbnailWidth: Record<ArtworkShape, string> = {
    poster: 'w-[27px]',
    wide: 'w-[71px]',
    square: 'w-10',
    round: 'w-10',
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * The global search palette: a field at the top, matches grouped by kind while typing, keyboard navigation,
 * and a link to the full results page. Everything inside resets when it closes.
 */
export function SearchPalette({ open, onOpenChange }: Props) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogPortal>
                <DialogOverlay className="bg-black/50" />
                <DialogPrimitive.Content
                    aria-describedby={undefined}
                    className="fixed top-[9vh] left-1/2 z-50 flex max-h-[78dvh] w-[min(640px,calc(100%-2rem))] -translate-x-1/2 flex-col overflow-hidden rounded-xl border bg-popover text-popover-foreground shadow-2xl duration-150 outline-none data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95"
                >
                    <DialogTitle className="sr-only">Search</DialogTitle>
                    <PaletteBody onClose={() => onOpenChange(false)} />
                </DialogPrimitive.Content>
            </DialogPortal>
        </Dialog>
    );
}

function PaletteBody({ onClose }: { onClose: () => void }) {
    const [query, setQuery] = useState('');
    const [suggestions, setSuggestions] = useState<SearchSuggestions | null>(
        null,
    );
    const [isLoading, setLoading] = useState(false);
    const [hasFailed, setFailed] = useState(false);
    const [activeIndex, setActiveIndex] = useState(0);
    const latestRequestId = useRef(0);
    const debounceTimer = useRef<number | undefined>(undefined);
    const listRef = useRef<HTMLDivElement>(null);
    const idPrefix = useId();
    const suggestRequest = useHttp<{ q: string }, SearchSuggestions>({
        q: '',
    });
    const { cancel } = suggestRequest;

    const term = query.trim();
    const isTooShort = term.length < minimumQueryLength;
    const groups = isTooShort || hasFailed ? [] : (suggestions?.groups ?? []);
    const rows = groups.flatMap((group) => group.items);
    const activeRow: MediaCard | null =
        activeIndex < rows.length ? rows[activeIndex] : null;
    const listId = `${idPrefix}-results`;
    const optionId = (index: number) => `${idPrefix}-option-${index}`;

    useEffect(
        () => () => {
            window.clearTimeout(debounceTimer.current);
            // Answers that arrive after the palette closed are dropped.
            latestRequestId.current += 1;
            cancel();
        },
        [cancel],
    );

    const fetchSuggestions = (value: string) => {
        latestRequestId.current += 1;
        const requestId = latestRequestId.current;
        const isLatest = () => requestId === latestRequestId.current;

        setLoading(true);
        cancel();
        suggestRequest.transform(() => ({ q: value }));
        suggestRequest
            .get(suggest.url(), {
                onSuccess: (response) => {
                    if (!isLatest()) {
                        return;
                    }

                    setSuggestions(response);
                    setFailed(false);
                    setActiveIndex(0);
                    listRef.current?.scrollTo({ top: 0 });
                },
                onHttpException: () => {
                    if (isLatest()) {
                        setFailed(true);
                    }
                },
                onNetworkError: () => {
                    if (isLatest()) {
                        setFailed(true);
                    }
                },
                onFinish: () => {
                    if (isLatest()) {
                        setLoading(false);
                    }
                },
            })
            .catch(() => {
                // Replaced by a newer query, or failed: handled above.
            });
    };

    const changeQuery = (value: string) => {
        setQuery(value);

        const nextTerm = value.trim();

        if (nextTerm === term) {
            return;
        }

        window.clearTimeout(debounceTimer.current);

        if (nextTerm.length < minimumQueryLength) {
            latestRequestId.current += 1;
            cancel();
            setSuggestions(null);
            setFailed(false);
            setLoading(false);

            return;
        }

        debounceTimer.current = window.setTimeout(
            () => fetchSuggestions(nextTerm),
            debounceMs,
        );
    };

    const visit = (href: string) => {
        onClose();
        router.visit(href);
    };

    // Ctrl/Cmd/Shift-clicks open a new tab or window: keep the palette open for more.
    const closeOnPlainClick = (event: ReactMouseEvent) => {
        if (
            event.button === 0 &&
            !event.metaKey &&
            !event.ctrlKey &&
            !event.shiftKey
        ) {
            onClose();
        }
    };

    const moveActiveRow = (step: number) => {
        const next = (activeIndex + step + rows.length) % rows.length;

        setActiveIndex(next);
        document
            .getElementById(optionId(next))
            ?.scrollIntoView({ block: 'nearest' });
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLInputElement>) => {
        if (event.nativeEvent.isComposing) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();

            if (rows.length > 0) {
                moveActiveRow(event.key === 'ArrowDown' ? 1 : -1);
            }

            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();

            if (activeRow !== null) {
                visit(activeRow.href);
            } else if (!isTooShort) {
                visit(search.url({ query: { q: term } }));
            }
        }
    };

    let message: string | null = null;

    if (isTooShort) {
        message = `Type at least ${minimumQueryLength} characters.`;
    } else if (hasFailed) {
        message = 'Search failed. Try again.';
    } else if (suggestions !== null && suggestions.groups.length === 0) {
        message = `No matches for “${suggestions.query}”.`;
    }

    let rowIndex = 0;

    return (
        <>
            <div className="flex h-[50px] shrink-0 items-center gap-2.5 border-b px-3.5">
                <Search
                    className="size-4 shrink-0 text-muted-foreground"
                    aria-hidden
                />
                <input
                    type="text"
                    role="combobox"
                    aria-label="Search"
                    aria-autocomplete="list"
                    aria-expanded={rows.length > 0}
                    aria-controls={rows.length > 0 ? listId : undefined}
                    aria-activedescendant={
                        activeRow !== null ? optionId(activeIndex) : undefined
                    }
                    value={query}
                    onChange={(event) => changeQuery(event.target.value)}
                    onKeyDown={handleKeyDown}
                    placeholder="Search…"
                    autoComplete="off"
                    autoCorrect="off"
                    spellCheck={false}
                    className="h-full min-w-0 flex-1 bg-transparent text-base outline-none placeholder:text-muted-foreground sm:text-[15px]"
                />
                {isLoading && (
                    <Spinner className="shrink-0 text-muted-foreground" />
                )}
                <KeyHint aria-hidden>Esc</KeyHint>
            </div>

            <div ref={listRef} className="min-h-0 flex-1 overflow-y-auto">
                {message !== null ? (
                    <p className="px-6 py-7 text-center text-sm text-muted-foreground">
                        {message}
                    </p>
                ) : (
                    rows.length > 0 && (
                        <div
                            id={listId}
                            role="listbox"
                            aria-label="Search results"
                            className="p-1.5"
                        >
                            {groups.map((group) => {
                                const headingId = `${idPrefix}-group-${group.type}`;

                                return (
                                    <div
                                        key={group.type}
                                        role="group"
                                        aria-labelledby={headingId}
                                    >
                                        <div
                                            id={headingId}
                                            className="px-2 pt-2 pb-1 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
                                        >
                                            {group.label}
                                        </div>
                                        {group.items.map((item) => {
                                            const index = rowIndex++;

                                            return (
                                                <ResultRow
                                                    key={`${item.type}-${item.id}`}
                                                    id={optionId(index)}
                                                    item={item}
                                                    query={
                                                        suggestions?.query ??
                                                        term
                                                    }
                                                    isActive={
                                                        index === activeIndex
                                                    }
                                                    onHover={() =>
                                                        setActiveIndex(index)
                                                    }
                                                    onClick={closeOnPlainClick}
                                                />
                                            );
                                        })}
                                    </div>
                                );
                            })}
                        </div>
                    )
                )}
            </div>

            <div className="flex shrink-0 items-center gap-3.5 border-t px-3.5 py-2.5 text-xs text-muted-foreground">
                {!isTooShort && (
                    <Link
                        href={search({ query: { q: term } })}
                        onClick={closeOnPlainClick}
                        className="inline-flex min-w-0 items-center gap-1 rounded-sm text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <span className="truncate">
                            All results for “{term}”
                        </span>
                        <ChevronRight
                            className="size-3.5 shrink-0"
                            aria-hidden
                        />
                    </Link>
                )}
                <span
                    className="ml-auto hidden shrink-0 items-center gap-3 sm:flex"
                    aria-hidden
                >
                    <span className="inline-flex items-center gap-1">
                        <KeyHint>↑</KeyHint>
                        <KeyHint>↓</KeyHint>
                        move
                    </span>
                    <span className="inline-flex items-center gap-1">
                        <KeyHint>↵</KeyHint>
                        open
                    </span>
                    <span className="inline-flex items-center gap-1">
                        <KeyHint>Esc</KeyHint>
                        close
                    </span>
                </span>
            </div>
        </>
    );
}

/**
 * One match: thumbnail, title with the matched part in bold, muted subtitle, and "↵" while active.
 */
function ResultRow({
    id,
    item,
    query,
    isActive,
    onHover,
    onClick,
}: {
    id: string;
    item: MediaCard;
    query: string;
    isActive: boolean;
    onHover: () => void;
    onClick: (event: ReactMouseEvent) => void;
}) {
    return (
        <Link
            id={id}
            href={item.href}
            role="option"
            aria-selected={isActive}
            tabIndex={-1}
            // Mouse movement, not mouseenter: rows scrolling under a resting pointer must not steal the
            // keyboard's active row.
            onMouseMove={isActive ? undefined : onHover}
            onClick={onClick}
            className={cn(
                'flex items-center gap-2.5 rounded-lg px-2 py-1.5 outline-none',
                isActive && 'bg-accent text-accent-foreground',
            )}
        >
            <span className="flex w-[71px] shrink-0 justify-center">
                <Artwork
                    src={item.thumbUrl}
                    alt=""
                    shape={item.shape}
                    type={item.type}
                    className={cn(
                        thumbnailWidth[item.shape],
                        item.shape !== 'round' && 'rounded',
                    )}
                />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium">
                    <HighlightedText text={item.title} query={query} />
                </span>
                {item.subtitle !== null && (
                    <span className="block truncate text-xs text-muted-foreground">
                        {item.subtitle}
                    </span>
                )}
            </span>
            <KeyHint aria-hidden className={cn(!isActive && 'invisible')}>
                ↵
            </KeyHint>
        </Link>
    );
}

/**
 * The text with the first case-insensitive occurrence of the query in bold.
 */
function HighlightedText({ text, query }: { text: string; query: string }) {
    const start =
        query === '' ? -1 : text.toLowerCase().indexOf(query.toLowerCase());

    if (start < 0) {
        return text;
    }

    const end = start + query.length;

    return (
        <>
            {text.slice(0, start)}
            <mark className="bg-transparent font-bold text-current">
                {text.slice(start, end)}
            </mark>
            {text.slice(end)}
        </>
    );
}
