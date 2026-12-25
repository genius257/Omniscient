import { EpisodeList } from '@/components/item/episode-list';
import { ItemSection } from '@/components/item/item-section';
import { TrackList } from '@/components/item/track-list';
import { MediaCardTile } from '@/components/media/media-card-tile';
import type { ItemChildren } from '@/types/item';

type Props = {
    childItems: ItemChildren;
};

/**
 * The items one level down, in the layout that fits them; nothing when there are none.
 */
export function ItemChildrenSection({ childItems }: Props) {
    switch (childItems.layout) {
        case 'grid':
            if (childItems.items.length === 0) {
                return null;
            }

            return (
                <ItemSection title={childItems.title}>
                    <ul className="grid grid-cols-[repeat(auto-fill,minmax(120px,1fr))] gap-4">
                        {childItems.items.map((card) => (
                            <li key={card.id} className="min-w-0">
                                <MediaCardTile card={card} />
                            </li>
                        ))}
                    </ul>
                </ItemSection>
            );
        case 'episodes':
            if (childItems.items.length === 0) {
                return null;
            }

            return (
                <ItemSection title={childItems.title}>
                    <EpisodeList episodes={childItems.items} />
                </ItemSection>
            );
        case 'tracks':
            if (childItems.discs.every((disc) => disc.tracks.length === 0)) {
                return null;
            }

            return (
                <ItemSection title={childItems.title}>
                    <TrackList discs={childItems.discs} />
                </ItemSection>
            );
    }
}
