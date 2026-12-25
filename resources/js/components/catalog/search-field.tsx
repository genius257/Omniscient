import { Search } from 'lucide-react';
import { useState } from 'react';
import { useCatalogNavigation } from '@/components/catalog/catalog-navigation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { search } from '@/routes';

type Props = {
    q: string;
    /** The current tab; a new search stays on it. */
    tabSlug: string;
};

/**
 * The search page's field, prefilled with the current term. A new term starts without filters.
 */
export function SearchField({ q, tabSlug }: Props) {
    const { visit } = useCatalogNavigation();
    const [value, setValue] = useState(q);
    const [shownQ, setShownQ] = useState(q);

    // Follow a search started elsewhere (the top-bar palette) while this page stays mounted.
    if (shownQ !== q) {
        setShownQ(q);
        setValue(q);
    }

    return (
        <form
            role="search"
            className="flex max-w-xl gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                visit(search.url({ query: { q: value.trim(), tab: tabSlug } }));
            }}
        >
            <div className="relative min-w-0 flex-1">
                <Search
                    className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden
                />
                <Input
                    type="search"
                    name="q"
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    placeholder="Search the libraries"
                    aria-label="Search"
                    className="pl-8"
                />
            </div>
            <Button type="submit" variant="secondary">
                Search
            </Button>
        </form>
    );
}
