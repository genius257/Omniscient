import { Head } from '@inertiajs/react';
import { FactCards } from '@/components/item/fact-cards';
import { FoldersTable } from '@/components/item/folders-table';
import { ItemChildrenSection } from '@/components/item/item-children';
import { ItemHero } from '@/components/item/item-hero';
import { ItemOverview } from '@/components/item/item-overview';
import { ItemSection } from '@/components/item/item-section';
import { MediaInfoTable } from '@/components/item/media-info-table';
import { PeopleGrid } from '@/components/item/people-grid';
import type { ItemPageProps } from '@/types/item';

/**
 * Any item's page (movie, show, season, episode, artist, album, track): the backdrop hero, then the sections
 * that have content - a track's fact cards, overview, child items, folders (admins), media info and cast and
 * crew.
 */
export default function ItemShow({
    item,
    availableOn,
    cards,
    versions,
    children: childItems,
    people,
    canSeeFiles,
    folders,
}: ItemPageProps) {
    const summary =
        item.summary !== null && item.summary.trim() !== ''
            ? item.summary
            : null;
    const hasPeople = people.cast.length > 0 || people.crew.length > 0;

    return (
        <>
            <Head title={item.title} />

            <div className="flex min-w-0 flex-col">
                <ItemHero item={item} availableOn={availableOn} />

                <div className="flex max-w-[1200px] min-w-0 flex-col gap-8 px-4 pt-2 pb-12 md:px-8">
                    {cards.length > 0 && <FactCards cards={cards} />}

                    {summary !== null && (
                        <ItemSection title="Overview">
                            <ItemOverview summary={summary} />
                        </ItemSection>
                    )}

                    {childItems !== null && (
                        <ItemChildrenSection childItems={childItems} />
                    )}

                    {folders !== null && folders.length > 0 && (
                        <ItemSection title="Folders">
                            <FoldersTable folders={folders} />
                        </ItemSection>
                    )}

                    {versions.length > 0 && (
                        <ItemSection title="Media info">
                            <MediaInfoTable
                                versions={versions}
                                canSeeFiles={canSeeFiles}
                            />
                        </ItemSection>
                    )}

                    {hasPeople && (
                        <ItemSection title="Cast & crew">
                            <PeopleGrid cast={people.cast} crew={people.crew} />
                        </ItemSection>
                    )}
                </div>
            </div>
        </>
    );
}

ItemShow.layout = (props: ItemPageProps) => ({
    breadcrumbs: props.breadcrumbs,
});
