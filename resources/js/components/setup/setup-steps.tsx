import Steps from '@/components/steps';
import type { Step } from '@/components/steps';

export type SetupStep = 'database' | 'admin' | 'preferences';

const steps: Step<SetupStep>[] = [
    { key: 'database', label: 'Database' },
    { key: 'admin', label: 'Admin account' },
    { key: 'preferences', label: 'Preferences' },
];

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
    return <Steps steps={steps} current={current} variant={variant} />;
}
