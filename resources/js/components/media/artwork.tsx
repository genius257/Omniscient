import { Disc3, Film, Music, Tv, User } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import type { ArtworkShape, MediaItemType } from '@/types/media';

// 6 px corners are the user-tuned poster radius; the theme's rounded-md is 8 px.
const aspect: Record<ArtworkShape, string> = {
    poster: 'aspect-[2/3] rounded-[6px]',
    wide: 'aspect-video rounded-[6px]',
    square: 'aspect-square rounded-[6px]',
    round: 'aspect-square rounded-full',
};

const fallbackIcon: Record<MediaItemType, LucideIcon> = {
    movie: Film,
    show: Tv,
    season: Tv,
    episode: Tv,
    artist: User,
    album: Disc3,
    track: Music,
};

type Props = {
    src: string | null;
    /** Accessible name; usually the item title. Pass an empty string when the title is shown next to it. */
    alt: string;
    shape: ArtworkShape;
    /** Picks the placeholder icon shown when there is no picture or it fails to load. */
    type: MediaItemType;
    className?: string;
    /** Eager-load pictures above the fold (item page hero); everything else loads lazily. */
    eager?: boolean;
};

/**
 * An item's picture in a fixed frame, with a neutral placeholder when the server has none or it fails to load.
 * The frame fills its container's width; size it from the parent (grid column, fixed width).
 */
export function Artwork({
    src,
    alt,
    shape,
    type,
    className,
    eager = false,
}: Props) {
    const [failedSrc, setFailedSrc] = useState<string | null>(null);
    const Icon = fallbackIcon[type];
    const showImage = src !== null && failedSrc !== src;

    return (
        <div
            className={cn(
                'relative w-full overflow-hidden bg-muted shadow-[inset_0_0_0_1px_rgb(255_255_255/0.07)]',
                aspect[shape],
                className,
            )}
        >
            {showImage ? (
                <img
                    src={src}
                    alt={alt}
                    loading={eager ? 'eager' : 'lazy'}
                    decoding="async"
                    onError={() => setFailedSrc(src)}
                    className="absolute inset-0 size-full object-cover"
                />
            ) : (
                <div
                    role={alt === '' ? undefined : 'img'}
                    aria-label={alt === '' ? undefined : alt}
                    className="absolute inset-0 grid place-items-center text-muted-foreground/60"
                >
                    <Icon className="size-1/4 max-h-10 max-w-10" aria-hidden />
                </div>
            )}
        </div>
    );
}
