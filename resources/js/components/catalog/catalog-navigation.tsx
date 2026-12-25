import { router, usePage } from '@inertiajs/react';
import {
    createContext,
    use,
    useCallback,
    useMemo,
    useRef,
    useState,
} from 'react';
import type { ReactNode } from 'react';
import {
    pickedViewKey,
    storeValue,
} from '@/components/catalog/catalog-storage';
import { toQueryString } from '@/components/catalog/catalog-url';
import type { CatalogLibrary } from '@/types/catalog';

type VisitOptions = {
    /** Replace the history entry instead of adding one. */
    replace?: boolean;
};

type NavigateOptions = VisitOptions & {
    /** Keep the `page` parameter (it is dropped by default: a new filter starts at the top). */
    keepPage?: boolean;
};

type CatalogNavigation = {
    /** The parameters of the catalog visit in flight, or null when none is. */
    pendingParams: URLSearchParams | null;
    /** Changes after every catalog visit that replaces the results; the results remount on it. */
    generation: number;
    /**
     * Builds the next URL from the current parameters (or the visit in flight, so quick clicks add up),
     * drops `page`, applies `change` and visits it.
     */
    navigate: (
        change: (params: URLSearchParams) => void,
        options?: NavigateOptions,
    ) => void;
    /** Visits a catalog URL that replaces the results (a saved view, "All items"). */
    visit: (href: string, options?: VisitOptions) => void;
};

const CatalogNavigationContext = createContext<CatalogNavigation | null>(null);

/**
 * InfiniteScroll remembers its loaded pages in the history entry, and `preserveState` visits carry that over
 * to the next entry. After a visit that replaces the results, forget it so the remounted list starts from
 * the server's page instead of the previous result set's.
 */
function forgetLoadedPages(): void {
    router.remember(null, 'inertia:infinite-scroll-data:items');
    router.remember(null, 'inertia:infinite-scroll-elements:items');
}

function currentUrl(href: string): URL {
    return new URL(href, window.location.origin);
}

export function CatalogNavigationProvider({
    children,
}: {
    children: ReactNode;
}) {
    const page = usePage();
    const pendingHref = useRef<string | null>(null);
    const [pending, setPending] = useState<string | null>(null);
    const [generation, setGeneration] = useState(0);

    const visit = useCallback((href: string, options: VisitOptions = {}) => {
        pendingHref.current = href;
        setPending(href);

        router.get(
            href,
            {},
            {
                preserveState: true,
                replace: options.replace ?? false,
                onSuccess: () => {
                    forgetLoadedPages();
                    setGeneration((value) => value + 1);
                },
                onFinish: () => {
                    // A newer visit cancels this one and stays pending.
                    if (pendingHref.current === href) {
                        pendingHref.current = null;
                        setPending(null);
                    }
                },
            },
        );
    }, []);

    const pageUrl = page.url;

    const navigate = useCallback(
        (
            change: (params: URLSearchParams) => void,
            options: NavigateOptions = {},
        ) => {
            const url = currentUrl(pendingHref.current ?? pageUrl);
            const params = new URLSearchParams(url.search);

            if (!options.keepPage) {
                params.delete('page');
            }

            change(params);
            visit(url.pathname + toQueryString(params), {
                replace: options.replace,
            });
        },
        [pageUrl, visit],
    );

    const pendingParams = useMemo(
        () => (pending === null ? null : currentUrl(pending).searchParams),
        [pending],
    );

    const value = useMemo(
        () => ({ pendingParams, generation, navigate, visit }),
        [pendingParams, generation, navigate, visit],
    );

    return (
        <CatalogNavigationContext value={value}>
            {children}
        </CatalogNavigationContext>
    );
}

export function useCatalogNavigation(): CatalogNavigation {
    const navigation = use(CatalogNavigationContext);

    if (navigation === null) {
        throw new Error(
            'useCatalogNavigation must be used inside CatalogNavigationProvider',
        );
    }

    return navigation;
}

/**
 * Clears every filter ("All items"); a saved view picked earlier no longer counts as edited afterwards.
 */
export function useResetFilters(
    library: CatalogLibrary | null,
    tabSlug: string,
    resetHref: string,
): () => void {
    const { visit } = useCatalogNavigation();

    return () => {
        if (library !== null) {
            storeValue('session', pickedViewKey(library.id, tabSlug), null);
        }

        visit(resetHref);
    };
}
