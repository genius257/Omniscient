import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { HeroText } from '@/types/item';

type Props = {
    href: string;
    tooltip: string | null;
    className?: string;
    children: ReactNode;
};

/**
 * A link from an item page to its library tab filtered by one value. It looks like the text around it
 * until hovered (callers add the hover style) and names the filter in a tooltip, shown on hover and on
 * keyboard focus.
 */
export function FilterLink({ href, tooltip, className, children }: Props) {
    const link = (
        <Link
            href={href}
            className={cn(
                'rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                className,
            )}
        >
            {children}
        </Link>
    );

    if (tooltip === null) {
        return link;
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>{link}</TooltipTrigger>
            <TooltipContent>{tooltip}</TooltipContent>
        </Tooltip>
    );
}

/**
 * One piece of hero text: a quiet link, underlined on hover, when it has an `href`; plain text otherwise.
 */
export function HeroTextLabel({ text }: { text: HeroText }) {
    if (text.href === null) {
        return text.label;
    }

    return (
        <FilterLink
            href={text.href}
            tooltip={text.tooltip}
            className="underline-offset-3 hover:underline"
        >
            {text.label}
        </FilterLink>
    );
}
