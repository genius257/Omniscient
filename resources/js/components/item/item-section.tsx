import { useId } from 'react';
import type { ReactNode } from 'react';

type Props = {
    title: string;
    children: ReactNode;
};

/**
 * One block of the item page below the hero, with a small heading.
 */
export function ItemSection({ title, children }: Props) {
    const headingId = useId();

    return (
        <section aria-labelledby={headingId} className="min-w-0">
            <h2 id={headingId} className="mb-2.5 text-[15px] font-semibold">
                {title}
            </h2>
            {children}
        </section>
    );
}
