import { Head } from '@inertiajs/react';
import { CatalogPage } from '@/components/catalog/catalog-page';
import { show } from '@/routes/libraries';
import type { CatalogPageProps } from '@/types/catalog';

export default function LibraryShow(props: CatalogPageProps) {
    const libraryTitle = props.library?.title ?? props.tab.label;
    const title =
        props.tabs.length > 1
            ? `${props.tab.label} · ${libraryTitle}`
            : libraryTitle;

    return (
        <>
            <Head title={title} />
            <CatalogPage {...props} />
        </>
    );
}

LibraryShow.layout = (props: CatalogPageProps) => ({
    breadcrumbs: [
        {
            title: props.library?.title ?? props.tab.label,
            href:
                props.library === null
                    ? props.resetHref
                    : show({ library: props.library.id }),
        },
    ],
});
