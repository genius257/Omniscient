import { Fragment } from 'react';
import { FilterLink } from '@/components/item/filter-link';
import { cn } from '@/lib/utils';
import type { HeroText } from '@/types/item';

type Props = {
    items: string[];
    className?: string;
};

type HighlightPillsProps = {
    /** Episode rows pass plain strings. */
    items: (HeroText | string)[];
    className?: string;
};

const pillClassName =
    'rounded-full border border-black/15 bg-white/50 px-2.5 py-0.5 text-xs font-medium [text-shadow:none] dark:border-white/20 dark:bg-black/35';

/**
 * Key facts as rounded pills ("4K", "Dolby Vision", "2 versions"): a thin light border on a dark translucent
 * fill, so they read on the hero backdrop. A pill with an `href` links to the library filtered by it; on
 * hover its border brightens and it gets the accent fill. Plain text for screen readers.
 */
export function HighlightPills({ items, className }: HighlightPillsProps) {
    if (items.length === 0) {
        return null;
    }

    return (
        <div className={cn('flex flex-wrap gap-1.5', className)}>
            {items.map((item, index) => {
                const text =
                    typeof item === 'string'
                        ? { label: item, href: null, tooltip: null }
                        : item;

                return (
                    <Fragment key={text.label}>
                        {index > 0 && ' '}
                        {text.href === null ? (
                            <span className={pillClassName}>{text.label}</span>
                        ) : (
                            <FilterLink
                                href={text.href}
                                tooltip={text.tooltip}
                                className={cn(
                                    pillClassName,
                                    'transition-colors hover:border-black/30 hover:bg-accent dark:hover:border-white/40 dark:hover:bg-accent',
                                )}
                            >
                                {text.label}
                            </FilterLink>
                        )}
                    </Fragment>
                );
            })}
        </div>
    );
}

/**
 * Stream flags ("default", "forced", "SDH", "commentary", "external") as small square pills.
 */
export function FlagPills({ items, className }: Props) {
    if (items.length === 0) {
        return null;
    }

    return (
        <span className={cn('inline-flex flex-wrap gap-1', className)}>
            {items.map((item, index) => (
                <Fragment key={item}>
                    {index > 0 && ' '}
                    <span className="rounded-[4px] border px-1.5 text-[11px] leading-4 text-muted-foreground">
                        {item}
                    </span>
                </Fragment>
            ))}
        </span>
    );
}
