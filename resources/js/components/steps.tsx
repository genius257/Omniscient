import { Check, Minus } from 'lucide-react';
import { cn } from '@/lib/utils';

export type Step<TKey extends string = string> = {
    key: TKey;
    label: string;
};

/**
 * "panel": vertical list on a dark side panel (setup).
 * "list": vertical list on the normal page background.
 * "compact": a row shown above the content on narrow screens.
 */
export type StepsVariant = 'panel' | 'list' | 'compact';

type StepState = 'done' | 'skipped' | 'current' | 'upcoming';

const markerStyles: Record<StepsVariant, Record<StepState, string>> = {
    panel: {
        done: 'bg-white/15 text-white',
        skipped: 'bg-white/15 text-white/60',
        current: 'bg-white text-zinc-900',
        upcoming: 'border border-white/30 text-white/60',
    },
    list: {
        done: 'bg-primary/10 text-primary',
        skipped: 'bg-muted text-muted-foreground',
        current: 'bg-primary text-primary-foreground',
        upcoming: 'border text-muted-foreground',
    },
    compact: {
        done: 'bg-primary/10 text-primary',
        skipped: 'bg-muted text-muted-foreground',
        current: 'bg-primary text-primary-foreground',
        upcoming: 'border text-muted-foreground',
    },
};

const labelStyles: Record<StepsVariant, Record<StepState, string>> = {
    panel: {
        done: 'text-white/80',
        skipped: 'text-white/60',
        current: 'font-medium text-white',
        upcoming: 'text-white/60',
    },
    list: {
        done: 'text-muted-foreground',
        skipped: 'text-muted-foreground',
        current: 'font-medium',
        upcoming: 'text-muted-foreground',
    },
    compact: {
        done: 'sr-only text-muted-foreground sm:not-sr-only',
        skipped: 'sr-only text-muted-foreground sm:not-sr-only',
        current: 'font-medium',
        upcoming: 'sr-only text-muted-foreground sm:not-sr-only',
    },
};

/**
 * A numbered step list with done, skipped, current and upcoming states.
 * Steps before the current one are done, or skipped when listed in `skipped`.
 */
export default function Steps<TKey extends string>({
    steps,
    current,
    skipped = [],
    variant,
}: {
    steps: Step<TKey>[];
    current: TKey;
    skipped?: TKey[];
    variant: StepsVariant;
}) {
    const currentIndex = steps.findIndex((step) => step.key === current);
    const isVertical = variant !== 'compact';

    return (
        <ol
            className={cn(
                'flex text-sm',
                isVertical ? 'flex-col gap-5' : 'items-center gap-2',
            )}
        >
            {steps.map((step, index) => {
                const state: StepState =
                    index < currentIndex
                        ? skipped.includes(step.key)
                            ? 'skipped'
                            : 'done'
                        : index === currentIndex
                          ? 'current'
                          : 'upcoming';

                return (
                    <li
                        key={step.key}
                        aria-current={state === 'current' ? 'step' : undefined}
                        className={cn(
                            'flex items-center',
                            isVertical ? 'gap-3' : 'gap-2 not-last:flex-1',
                        )}
                    >
                        <span
                            className={cn(
                                'flex shrink-0 items-center justify-center rounded-full text-xs font-medium',
                                isVertical ? 'size-7' : 'size-6',
                                markerStyles[variant][state],
                            )}
                        >
                            {state === 'done' ? (
                                <Check className="size-3.5" />
                            ) : state === 'skipped' ? (
                                <Minus className="size-3.5" />
                            ) : (
                                index + 1
                            )}
                        </span>
                        <span className={labelStyles[variant][state]}>
                            {step.label}
                            {state === 'done' && (
                                <span className="sr-only"> (done)</span>
                            )}
                            {state === 'skipped' && (
                                <span
                                    className={
                                        variant === 'list'
                                            ? 'text-xs'
                                            : 'sr-only'
                                    }
                                >
                                    {' '}
                                    (skipped)
                                </span>
                            )}
                        </span>
                        {!isVertical && index < steps.length - 1 && (
                            <span
                                aria-hidden="true"
                                className="h-px min-w-3 flex-1 bg-border"
                            />
                        )}
                    </li>
                );
            })}
        </ol>
    );
}
