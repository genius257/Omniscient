import { Link } from '@inertiajs/react';
import { Artwork } from '@/components/media/artwork';
import { cn } from '@/lib/utils';
import type { MediaCard } from '@/types/media';

type Props = {
    card: MediaCard;
    /** "title-and-subtitle" (default, user-approved for library grids), "title" or "none". */
    caption?: 'title-and-subtitle' | 'title' | 'none';
    className?: string;
};

/**
 * A poster (or still, cover, portrait) with its caption, linking to the item page. Lay tiles out in a grid
 * such as `grid-cols-[repeat(auto-fill,minmax(120px,1fr))] gap-4` (approved values: 120 px, 16 px gap;
 * use a wider minimum for `wide` cards).
 */
export function MediaCardTile({
    card,
    caption = 'title-and-subtitle',
    className,
}: Props) {
    return (
        <Link
            href={card.href}
            className={cn(
                'group block min-w-0 rounded-[6px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                className,
            )}
        >
            <Artwork
                src={card.thumbUrl}
                alt={caption === 'none' ? card.title : ''}
                shape={card.shape}
                type={card.type}
                className="transition group-hover:brightness-110"
            />
            {caption !== 'none' && (
                <div
                    className={cn(
                        'mt-1.5 min-w-0',
                        card.shape === 'round' && 'text-center',
                    )}
                >
                    <div className="truncate text-sm leading-tight font-medium">
                        {card.title}
                    </div>
                    {caption === 'title-and-subtitle' && card.subtitle && (
                        <div className="truncate text-xs text-muted-foreground">
                            {card.subtitle}
                        </div>
                    )}
                </div>
            )}
        </Link>
    );
}
