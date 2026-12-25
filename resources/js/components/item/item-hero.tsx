import { Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { Fragment, useState } from 'react';
import { HeroTextLabel } from '@/components/item/filter-link';
import { HighlightPills } from '@/components/item/pills';
import { Artwork } from '@/components/media/artwork';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { HeroText, ItemCopy, ItemDetails } from '@/types/item';

type Props = {
    item: ItemDetails;
    availableOn: ItemCopy[];
};

/**
 * The top of an item page: the backdrop faded into the page at the bottom and the left, with the poster and
 * the key facts aligned to its bottom (user-approved: 380 px high on `md`+, backdrop at 50 %, poster 180 px).
 * On phones the poster stacks above the text and the hero grows to fit.
 */
export function ItemHero({ item, availableOn }: Props) {
    const [failedArtUrl, setFailedArtUrl] = useState<string | null>(null);
    const showBackdrop = item.artUrl !== null && failedArtUrl !== item.artUrl;

    return (
        <div
            className={cn(
                'relative isolate overflow-hidden',
                !showBackdrop && 'bg-muted',
            )}
        >
            {showBackdrop && (
                <img
                    src={item.artUrl ?? undefined}
                    alt=""
                    decoding="async"
                    onError={() => setFailedArtUrl(item.artUrl)}
                    className="absolute inset-0 -z-10 size-full object-cover opacity-50"
                />
            )}
            <div
                aria-hidden
                className="absolute inset-0 -z-10 bg-linear-to-t from-background from-2% to-transparent to-65%"
            />
            <div
                aria-hidden
                className="absolute inset-0 -z-10 bg-linear-to-r from-background/85 to-transparent to-60%"
            />

            <div className="flex max-w-[1200px] flex-col gap-4 px-4 pt-6 pb-6 md:min-h-[380px] md:flex-row md:items-end md:gap-7 md:px-8 md:pb-7">
                <div
                    className={cn(
                        'shrink-0',
                        item.shape === 'wide'
                            ? 'w-[200px] md:w-[320px]'
                            : 'w-[120px] md:w-[180px]',
                    )}
                >
                    <Artwork
                        src={item.thumbUrl}
                        alt={item.title}
                        shape={item.shape}
                        type={item.type}
                        eager
                        className="shadow-[0_10px_30px_rgb(0_0_0/0.5),inset_0_0_0_1px_rgb(255_255_255/0.08)]"
                    />
                </div>

                <div className="min-w-0 dark:[text-shadow:0_1px_10px_rgb(0_0_0/0.45)]">
                    <h1 className="text-2xl leading-tight font-semibold break-words md:text-[2rem] md:leading-[1.1]">
                        {item.title}
                    </h1>
                    {item.originalTitle !== null && (
                        <p className="mt-1 text-muted-foreground">
                            {item.originalTitle}
                        </p>
                    )}
                    {item.meta.length > 0 && (
                        <HeroLine
                            parts={item.meta}
                            className="mt-2 text-foreground/90"
                        />
                    )}
                    {item.meta2.length > 0 && (
                        <HeroLine
                            parts={item.meta2}
                            className="mt-0.5 text-muted-foreground"
                        />
                    )}

                    <HighlightPills items={item.highlights} className="mt-3" />

                    {item.links.length > 0 && (
                        <div className="mt-3 flex flex-wrap gap-2">
                            {item.links.map((link) => (
                                <Button
                                    key={link.url}
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="h-7 gap-1.5 bg-background/60 px-2.5 text-xs [text-shadow:none]"
                                >
                                    <a
                                        href={link.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        {link.label}
                                        <ExternalLink
                                            aria-hidden
                                            className="size-3"
                                        />
                                        <span className="sr-only">
                                            {' (opens in a new tab)'}
                                        </span>
                                    </a>
                                </Button>
                            ))}
                        </div>
                    )}

                    {availableOn.length > 1 && (
                        <AvailableOn copies={availableOn} />
                    )}
                </div>
            </div>
        </div>
    );
}

/**
 * A hero line: its parts joined with " · ", the segments of one part (genres) with ", "; segments with an
 * `href` are quiet links.
 */
function HeroLine({
    parts,
    className,
}: {
    parts: HeroText[][];
    className: string;
}) {
    return (
        <p className={className}>
            {parts.map((part, partIndex) => (
                // Parts have no ID; their position within the line is stable.
                <Fragment key={`${partIndex}:${part[0]?.label}`}>
                    {partIndex > 0 && ' · '}
                    {part.map((segment, segmentIndex) => (
                        <Fragment key={`${segmentIndex}:${segment.label}`}>
                            {segmentIndex > 0 && ', '}
                            {/* A segment moves to the next line whole ("Added 2023-09-27" never breaks at a
                                hyphen); only one longer than the line wraps inside. */}
                            <span className="inline-block max-w-full">
                                <HeroTextLabel text={segment} />
                            </span>
                        </Fragment>
                    ))}
                </Fragment>
            ))}
        </p>
    );
}

/**
 * "Available on: Server A (Movies) · Server B (Films)", linking every copy but this page's own.
 */
function AvailableOn({ copies }: { copies: ItemCopy[] }) {
    return (
        <p className="mt-3 text-sm text-muted-foreground">
            Available on:{' '}
            {copies.map((copy, index) => {
                const label = `${copy.serverName} (${copy.libraryTitle})`;

                return (
                    <Fragment key={copy.itemId}>
                        {index > 0 && ' · '}
                        {copy.current ? (
                            <span className="text-foreground">
                                {label}
                                <span className="sr-only">
                                    {' (this page)'}
                                </span>
                            </span>
                        ) : (
                            <Link
                                href={copy.href}
                                className="rounded-sm text-foreground underline decoration-foreground/30 underline-offset-4 hover:decoration-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                {label}
                            </Link>
                        )}
                    </Fragment>
                );
            })}
        </p>
    );
}
