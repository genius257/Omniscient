import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/**
 * A small keyboard key ("Esc", "↵", "⌘ K") in hints next to controls.
 */
export function KeyHint({ className, ...props }: ComponentProps<'kbd'>) {
    return (
        <kbd
            className={cn(
                'inline-flex h-5 shrink-0 items-center rounded border bg-muted px-1.5 font-sans text-[11px] leading-none font-medium whitespace-nowrap text-muted-foreground',
                className,
            )}
            {...props}
        />
    );
}
