import { Head } from '@inertiajs/react';
import { CatalogPage } from '@/components/catalog/catalog-page';
import { search } from '@/routes';
import type { SearchPageProps } from '@/types/catalog';

/**
 * "All results for …": every match of `q` with the library filters, per item type.
 */
export default function SearchIndex(props: SearchPageProps) {
    const term = props.q.trim();

    return (
        <>
            <Head title={term === '' ? 'Search' : `Search: ${term}`} />
            <CatalogPage {...props} />
        </>
    );
}

SearchIndex.layout = {
    breadcrumbs: [
        {
            title: 'Search',
            href: search(),
        },
    ],
};
