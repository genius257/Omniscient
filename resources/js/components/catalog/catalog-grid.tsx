import { InfiniteScroll } from '@inertiajs/react';
import { MediaCardTile } from '@/components/media/media-card-tile';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import type { CatalogItem } from '@/types/catalog';
import type { ArtworkShape, MediaItemType } from '@/types/media';

const shapes: Record<MediaItemType, ArtworkShape> = {
    movie: 'poster',
    show: 'poster',
    season: 'poster',
    episode: 'wide',
    artist: 'round',
    album: 'square',
    track: 'square',
};

const skeletonFrame: Record<ArtworkShape, string> = {
    poster: 'aspect-[2/3] rounded-md',
    wide: 'aspect-video rounded-md',
    square: 'aspect-square rounded-md',
    round: 'aspect-square rounded-full',
};

/** Skeleton tiles shown while the next (or previous) page loads. */
const skeletonTileCount = 8;

function gridColumns(shape: ArtworkShape): string {
    // User-tuned: 120 px poster minimum; episode stills need more room.
    return shape === 'wide'
        ? 'grid-cols-[repeat(auto-fill,minmax(220px,1fr))]'
        : 'grid-cols-[repeat(auto-fill,minmax(120px,1fr))]';
}

function SkeletonTiles({
    shape,
    className,
}: {
    shape: ArtworkShape;
    className?: string;
}) {
    return (
        <div
            className={cn('grid gap-4', gridColumns(shape), className)}
            aria-hidden
        >
            {Array.from({ length: skeletonTileCount }, (_, index) => (
                <div key={index} className="min-w-0">
                    <Skeleton className={skeletonFrame[shape]} />
                    <Skeleton className="mt-2 h-3 w-3/4" />
                    <Skeleton className="mt-1.5 h-2.5 w-1/3" />
                </div>
            ))}
        </div>
    );
}

type Props = {
    items: CatalogItem[];
    tabType: MediaItemType;
};

/**
 * The poster grid with infinite scroll. Each tile carries its `letter` for the A-Z strip.
 */
export function CatalogGrid({ items, tabType }: Props) {
    const shape = shapes[tabType];

    return (
        <InfiniteScroll
            data="items"
            buffer={800}
            className={cn('grid gap-4', gridColumns(shape))}
            previous={({ loading }) =>
                loading && <SkeletonTiles shape={shape} className="pb-4" />
            }
            next={({ loading }) =>
                loading && <SkeletonTiles shape={shape} className="pt-4" />
            }
        >
            {items.map((item) => (
                <div
                    key={item.id}
                    data-letter={item.letter}
                    className="min-w-0"
                >
                    <MediaCardTile card={item} />
                </div>
            ))}
        </InfiniteScroll>
    );
}
