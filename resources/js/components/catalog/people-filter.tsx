import { useHttp, usePage } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type {
    KeyboardEvent as ReactKeyboardEvent,
    MouseEvent as ReactMouseEvent,
} from 'react';
import { useCatalogNavigation } from '@/components/catalog/catalog-navigation';
import {
    optionParamValues,
    setOptionParamValues,
} from '@/components/catalog/catalog-url';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { suggest } from '@/routes/people';
import type {
    PeopleFilterDefinition,
    PeopleSuggestions,
    PersonSuggestion,
} from '@/types/catalog';
import type { MediaItemType } from '@/types/media';

const numberFormat = new Intl.NumberFormat();

const minimumQueryLength = 2;
const debounceMs = 200;

/**
 * Where people are searched: the tab's item type and, on library pages, the library (null on the search page).
 */
export type PeopleSearchScope = {
    type: MediaItemType;
    library: number | null;
};

type SuggestQuery = {
    kind: string;
    type: string;
    q: string;
    library?: number;
    filters: string;
};

/**
 * "Find an actor", "Find a director", "Find a writer".
 */
function findPhrase(label: string): string {
    const noun = label.toLocaleLowerCase();

    return `Find ${/^[aeiou]/.test(noun) ? 'an' : 'a'} ${noun}`;
}

/**
 * A person filter (actor, director, writer): the picked people as removable chips, then a search field that
 * lists up to eight matches with their item counts while typing. Arrow keys move the highlight, Enter or a
 * click adds the highlighted person, Escape clears the field. Picks change the URL like any other filter.
 */
export function PeopleFilter({
    filter,
    scope,
}: {
    filter: PeopleFilterDefinition;
    scope: PeopleSearchScope;
}) {
    const { navigate, pendingParams } = useCatalogNavigation();
    const pageUrl = usePage().url;
    const [query, setQuery] = useState('');
    const [matches, setMatches] = useState<PersonSuggestion[] | null>(null);
    const [activeIndex, setActiveIndex] = useState(0);
    const latestRequestId = useRef(0);
    const debounceTimer = useRef<number | undefined>(undefined);
    const inputRef = useRef<HTMLInputElement>(null);
    const idPrefix = useId();
    const suggestRequest = useHttp<SuggestQuery, PeopleSuggestions>({
        kind: filter.key,
        type: scope.type,
        q: '',
        filters: '',
    });
    const { cancel } = suggestRequest;

    const term = query.trim();
    const isTooShort = term.length < minimumQueryLength;
    const picked = new Set(filter.selected);
    // The backend sends picks in code point order; sorting the same way keeps a new chip from jumping when
    // the response arrives.
    const chips = [...filter.selected].sort();
    const rows =
        isTooShort || matches === null
            ? []
            : matches.filter((person) => !picked.has(person.name));
    const showsList = !isTooShort && matches !== null;
    const highlighted = Math.min(activeIndex, rows.length - 1);
    const listId = `${idPrefix}-matches`;
    const optionId = (index: number) => `${idPrefix}-match-${index}`;
    const phrase = findPhrase(filter.label);

    useEffect(
        () => () => {
            window.clearTimeout(debounceTimer.current);
            // Answers that arrive after the section unmounted are dropped.
            latestRequestId.current += 1;
            cancel();
        },
        [cancel],
    );

    const stopSearching = () => {
        window.clearTimeout(debounceTimer.current);
        latestRequestId.current += 1;
        cancel();
        setMatches(null);
        setActiveIndex(0);
    };

    const fetchMatches = (value: string) => {
        latestRequestId.current += 1;
        const requestId = latestRequestId.current;
        const isLatest = () => requestId === latestRequestId.current;
        // A failed request shows no list rather than an error.
        const hideList = () => {
            if (isLatest()) {
                setMatches(null);
            }
        };

        // The page's own query (or the visit in flight): its filters, and on the search page its search text,
        // narrow the counts to the items listed, so a picked person never leaves the list empty.
        const pageParams = new URLSearchParams(
            pendingParams ??
                new URL(pageUrl, window.location.origin).searchParams,
        );
        pageParams.delete('page');

        cancel();
        suggestRequest.transform(() => ({
            kind: filter.key,
            type: scope.type,
            q: value,
            ...(scope.library === null ? {} : { library: scope.library }),
            filters: pageParams.toString(),
        }));
        suggestRequest
            .get(suggest.url(), {
                onSuccess: (response) => {
                    if (!isLatest()) {
                        return;
                    }

                    setMatches(response.people);
                    setActiveIndex(0);
                },
                onError: hideList,
                onHttpException: hideList,
                onNetworkError: hideList,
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
            stopSearching();

            return;
        }

        debounceTimer.current = window.setTimeout(
            () => fetchMatches(nextTerm),
            debounceMs,
        );
    };

    const clearField = () => {
        setQuery('');
        stopSearching();
    };

    const add = (name: string) => {
        clearField();
        navigate((params) => {
            const current = optionParamValues(params, filter.key).filter(
                (value) => value !== name,
            );

            setOptionParamValues(params, filter.key, [...current, name]);
        });
    };

    const remove = (name: string, event: ReactMouseEvent) => {
        // The chip's button goes away; a keyboard user continues in the field.
        if (event.detail === 0) {
            inputRef.current?.focus();
        }

        navigate((params) => {
            setOptionParamValues(
                params,
                filter.key,
                optionParamValues(params, filter.key).filter(
                    (value) => value !== name,
                ),
            );
        });
    };

    const moveHighlight = (step: number) => {
        const next = (highlighted + step + rows.length) % rows.length;

        setActiveIndex(next);
        document
            .getElementById(optionId(next))
            ?.scrollIntoView({ block: 'nearest' });
    };

    const handleKeyDown = (event: ReactKeyboardEvent<HTMLInputElement>) => {
        if (event.nativeEvent.isComposing) {
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowUp':
                event.preventDefault();

                if (rows.length > 0) {
                    moveHighlight(event.key === 'ArrowDown' ? 1 : -1);
                }

                return;
            case 'Enter':
                event.preventDefault();

                if (rows.length > 0) {
                    add(rows[highlighted].name);
                }

                return;
            case 'Escape':
                // An empty field leaves Escape to the drawer.
                if (query !== '') {
                    event.preventDefault();
                    clearField();
                }

                return;
        }
    };

    return (
        <div className="grid gap-2">
            {chips.length > 0 && (
                <ul className="flex flex-wrap gap-1.5">
                    {chips.map((name) => (
                        <li
                            key={name}
                            className="inline-flex max-w-full items-center gap-0.5 rounded-full border bg-muted/40 py-px pr-0.5 pl-2.5 text-[13px] leading-5"
                        >
                            <span className="min-w-0 truncate" title={name}>
                                {name}
                            </span>
                            <button
                                type="button"
                                onClick={(event) => remove(name, event)}
                                aria-label={`Remove ${name}`}
                                className="grid size-5 shrink-0 place-items-center rounded-full text-muted-foreground outline-none hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <X className="size-3" aria-hidden />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <div className="relative">
                <Search
                    className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                    aria-hidden
                />
                <Input
                    ref={inputRef}
                    type="text"
                    role="combobox"
                    aria-label={phrase}
                    aria-autocomplete="list"
                    aria-expanded={rows.length > 0}
                    aria-controls={rows.length > 0 ? listId : undefined}
                    aria-activedescendant={
                        rows.length > 0 ? optionId(highlighted) : undefined
                    }
                    // Escape clears this field; the phone drawer stays open for that key press.
                    data-clears-on-escape=""
                    value={query}
                    onChange={(event) => changeQuery(event.target.value)}
                    onKeyDown={handleKeyDown}
                    placeholder={`${phrase}…`}
                    autoComplete="off"
                    autoCorrect="off"
                    spellCheck={false}
                    className="h-8 pl-8"
                />
            </div>

            {showsList && (
                <div className="rounded-md border p-1">
                    {rows.length === 0 ? (
                        <p className="px-2 py-1 text-sm text-muted-foreground">
                            No matches.
                        </p>
                    ) : (
                        <div
                            id={listId}
                            role="listbox"
                            aria-label={`${filter.label} matches`}
                            className="grid gap-px"
                        >
                            {rows.map((person, index) => (
                                <div
                                    key={person.name}
                                    id={optionId(index)}
                                    role="option"
                                    aria-selected={index === highlighted}
                                    // Mouse movement, not mouseenter: a resting pointer must not take over the
                                    // keyboard's highlight when the list changes under it.
                                    onMouseMove={
                                        index === highlighted
                                            ? undefined
                                            : () => setActiveIndex(index)
                                    }
                                    // Keep the focus in the field so typing and arrow keys go on working.
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onClick={() => add(person.name)}
                                    className={cn(
                                        'flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1 text-sm',
                                        index === highlighted &&
                                            'bg-accent text-accent-foreground',
                                    )}
                                >
                                    <span
                                        className="min-w-0 flex-1 truncate"
                                        title={person.name}
                                    >
                                        {person.name}
                                    </span>
                                    <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                        {numberFormat.format(person.count)}
                                    </span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
