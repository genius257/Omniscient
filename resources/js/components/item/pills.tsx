import { Fragment } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    items: string[];
    className?: string;
};

/**
 * Key facts as rounded pills ("4K", "Dolby Vision", "2 versions"): a thin light border on a dark translucent
 * fill, so they read on the hero backdrop. Plain text for screen readers.
 */
export function HighlightPills({ items, className }: Props) {
    if (items.length === 0) {
        return null;
    }

    return (
        <div className={cn('flex flex-wrap gap-1.5', className)}>
            {items.map((item, index) => (
                <Fragment key={item}>
                    {index > 0 && ' '}
                    <span className="rounded-full border border-black/15 bg-white/50 px-2.5 py-0.5 text-xs font-medium [text-shadow:none] dark:border-white/20 dark:bg-black/35">
                        {item}
                    </span>
                </Fragment>
            ))}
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
