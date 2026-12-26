import { Fragment, useId } from 'react';
import { HeroTextLabel } from '@/components/item/filter-link';
import type { FactCard } from '@/types/item';

type Props = {
    cards: FactCard[];
};

/**
 * A track's facts as cards side by side under the hero, stacked on phones (user-approved layout T3): each a
 * small upper-case title over a list of labels and values. A value moves to the next line whole ("album
 * -5.1 dB" never breaks before "dB"); only one longer than the line wraps inside.
 */
export function FactCards({ cards }: Props) {
    return (
        <div className="grid min-w-0 gap-3.5 md:grid-cols-2">
            {cards.map((card) => (
                <FactCardSection key={card.title} card={card} />
            ))}
        </div>
    );
}

function FactCardSection({ card }: { card: FactCard }) {
    const headingId = useId();

    return (
        <section
            aria-labelledby={headingId}
            className="min-w-0 rounded-lg border bg-card px-4 py-3.5"
        >
            <h2
                id={headingId}
                className="mb-2.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {card.title}
            </h2>
            <dl className="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm sm:grid-cols-[8.75rem_minmax(0,1fr)]">
                {card.rows.map((row) => (
                    <Fragment key={row.label}>
                        <dt className="text-muted-foreground">{row.label}</dt>
                        <dd className="min-w-0 break-words">
                            {row.values.map((value, index) => (
                                <Fragment key={`${index}:${value.label}`}>
                                    {index > 0 && ', '}
                                    <span className="inline-block max-w-full">
                                        <HeroTextLabel text={value} />
                                    </span>
                                </Fragment>
                            ))}
                        </dd>
                    </Fragment>
                ))}
            </dl>
        </section>
    );
}
