import { useHttp } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import DiagnosticsController from '@/actions/App/Http/Controllers/Admin/DiagnosticsController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type {
    DiagnosticsLibrary,
    DiagnosticsSearchItem,
    DiagnosticsSearchResponse,
} from '@/types';

const minimumQueryLength = 2;
const debounceMs = 300;

type Props = {
    serverId: number;
    libraries: DiagnosticsLibrary[];
    pickedItems: DiagnosticsSearchItem[];
    onAdd: (item: DiagnosticsSearchItem) => void;
    onRemove: (item: DiagnosticsSearchItem) => void;
};

/**
 * Search the server's synced items and hand-pick extra ones for the export.
 */
export default function ExtraItemsPicker({
    serverId,
    libraries,
    pickedItems,
    onAdd,
    onRemove,
}: Props) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<DiagnosticsSearchItem[] | null>(
        null,
    );
    const [hasSearchFailed, setSearchFailed] = useState(false);
    const debounceTimer = useRef<number | undefined>(undefined);
    const searchRequest = useHttp<
        { server: number; query: string },
        DiagnosticsSearchResponse
    >({ server: serverId, query: '' });

    useEffect(() => () => window.clearTimeout(debounceTimer.current), []);

    const search = (term: string) => {
        searchRequest.cancel();
        searchRequest.transform(() => ({ server: serverId, query: term }));
        searchRequest
            .get(DiagnosticsController.search.url(), {
                onSuccess: (response) => {
                    setSearchFailed(false);
                    setResults(response.items);
                },
                onHttpException: () => setSearchFailed(true),
                onNetworkError: () => setSearchFailed(true),
            })
            .catch(() => {
                // Cancelled by a newer search, or failed: handled above.
            });
    };

    const changeQuery = (value: string) => {
        setQuery(value);
        window.clearTimeout(debounceTimer.current);

        const term = value.trim();

        if (term.length < minimumQueryLength) {
            searchRequest.cancel();
            setResults(null);
            setSearchFailed(false);

            return;
        }

        debounceTimer.current = window.setTimeout(
            () => search(term),
            debounceMs,
        );
    };

    const libraryTitle = (libraryId: number): string | undefined =>
        libraries.find((library) => library.id === libraryId)?.title;

    const isPicked = (item: DiagnosticsSearchItem): boolean =>
        pickedItems.some((picked) => picked.ratingKey === item.ratingKey);

    return (
        <div className="grid gap-4">
            <div className="grid gap-2">
                <Label htmlFor="diagnostics-search">Find an item</Label>
                <div className="relative">
                    <Input
                        id="diagnostics-search"
                        type="search"
                        value={query}
                        onChange={(event) => changeQuery(event.target.value)}
                        placeholder="Title"
                        autoComplete="off"
                        className="pr-9"
                    />
                    {searchRequest.processing && (
                        <Spinner className="absolute top-2.5 right-3 text-muted-foreground" />
                    )}
                </div>
            </div>

            {hasSearchFailed ? (
                <p className="text-sm text-destructive">
                    The search did not work. Try again.
                </p>
            ) : (
                results !== null &&
                (results.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Nothing found.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {results.map((item) => (
                            <li
                                key={item.ratingKey}
                                className="flex items-center justify-between gap-4 px-4 py-2 text-sm"
                            >
                                <ItemLabel
                                    item={item}
                                    libraryTitle={libraryTitle(item.libraryId)}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={isPicked(item)}
                                    onClick={() => onAdd(item)}
                                >
                                    {isPicked(item) ? (
                                        'Added'
                                    ) : (
                                        <>
                                            <Plus />
                                            Add
                                        </>
                                    )}
                                </Button>
                            </li>
                        ))}
                    </ul>
                ))
            )}

            {pickedItems.length > 0 && (
                <div className="grid gap-2">
                    <p className="text-sm font-medium">Picked items</p>
                    <ul className="divide-y rounded-lg border">
                        {pickedItems.map((item) => (
                            <li
                                key={item.ratingKey}
                                className="flex items-center justify-between gap-4 px-4 py-2 text-sm"
                            >
                                <ItemLabel
                                    item={item}
                                    libraryTitle={libraryTitle(item.libraryId)}
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => onRemove(item)}
                                >
                                    <X />
                                    <span className="sr-only">
                                        Remove {item.title}
                                    </span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}

function ItemLabel({
    item,
    libraryTitle,
}: {
    item: DiagnosticsSearchItem;
    libraryTitle: string | undefined;
}) {
    return (
        <span className="grid min-w-0 gap-0.5">
            <span className="truncate font-medium">
                {item.title}
                {item.year !== null && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        ({item.year})
                    </span>
                )}
            </span>
            <span className="truncate text-xs text-muted-foreground">
                {[item.type, libraryTitle].filter(Boolean).join(' · ')}
            </span>
        </span>
    );
}
