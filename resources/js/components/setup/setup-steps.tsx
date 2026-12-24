import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

export type SetupStep = 'database' | 'admin' | 'preferences';

type StepState = 'done' | 'current' | 'upcoming';

const steps: { key: SetupStep; label: string }[] = [
    { key: 'database', label: 'Database' },
    { key: 'admin', label: 'Admin account' },
    { key: 'preferences', label: 'Preferences' },
];

const markerStyles: Record<'panel' | 'compact', Record<StepState, string>> = {
    panel: {
        done: 'bg-white/15 text-white',
        current: 'bg-white text-zinc-900',
        upcoming: 'border border-white/30 text-white/60',
    },
    compact: {
        done: 'bg-primary/10 text-primary',
        current: 'bg-primary text-primary-foreground',
        upcoming: 'border text-muted-foreground',
    },
};

const labelStyles: Record<'panel' | 'compact', Record<StepState, string>> = {
    panel: {
        done: 'text-white/80',
        current: 'font-medium text-white',
        upcoming: 'text-white/60',
    },
    compact: {
        done: 'sr-only text-muted-foreground sm:not-sr-only',
        current: 'font-medium',
        upcoming: 'sr-only text-muted-foreground sm:not-sr-only',
    },
};

/**
 * The setup steps with done, current and upcoming states.
 * "panel" is the vertical list on the dark side panel; "compact" is the row shown above the form on narrow screens.
 */
export default function SetupSteps({
    current,
    variant,
}: {
    current: SetupStep;
    variant: 'panel' | 'compact';
}) {
    const currentIndex = steps.findIndex((step) => step.key === current);

    return (
        <ol
            className={cn(
                'flex text-sm',
                variant === 'panel' ? 'flex-col gap-5' : 'items-center gap-2',
            )}
        >
            {steps.map((step, index) => {
                const state: StepState =
                    index < currentIndex
                        ? 'done'
                        : index === currentIndex
                          ? 'current'
                          : 'upcoming';

                return (
                    <li
                        key={step.key}
                        aria-current={state === 'current' ? 'step' : undefined}
                        className={cn(
                            'flex items-center',
                            variant === 'panel'
                                ? 'gap-3'
                                : 'gap-2 not-last:flex-1',
                        )}
                    >
                        <span
                            className={cn(
                                'flex shrink-0 items-center justify-center rounded-full text-xs font-medium',
                                variant === 'panel' ? 'size-7' : 'size-6',
                                markerStyles[variant][state],
                            )}
                        >
                            {state === 'done' ? (
                                <Check className="size-3.5" />
                            ) : (
                                index + 1
                            )}
                        </span>
                        <span className={labelStyles[variant][state]}>
                            {step.label}
                            {state === 'done' && (
                                <span className="sr-only"> (done)</span>
                            )}
                        </span>
                        {variant === 'compact' && index < steps.length - 1 && (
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
