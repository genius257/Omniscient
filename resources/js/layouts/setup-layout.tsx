import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import SetupSteps from '@/components/setup/setup-steps';
import type { SetupStep } from '@/components/setup/setup-steps';

/**
 * Props a setup page passes to this layout, e.g. `Page.layout = [SetupLayout, { step, title, description }]`.
 */
export type SetupLayoutOptions = {
    step: SetupStep;
    title: string;
    description: string;
};

/**
 * First-run setup: steps on the left, the current step's form on the right.
 * On narrow screens the side panel is hidden and the steps collapse to a compact row above the form.
 */
export default function SetupLayout({
    step,
    title,
    description,
    children,
}: SetupLayoutOptions & { children?: ReactNode }) {
    return (
        <div className="min-h-dvh lg:grid lg:grid-cols-2">
            <aside className="hidden bg-zinc-900 p-10 text-white lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col dark:border-r">
                <div className="flex items-center gap-2 text-lg font-medium">
                    <AppLogoIcon className="size-8 fill-current" />
                    Omniscient
                </div>
                <div className="flex flex-1 flex-col justify-center gap-8">
                    <p className="text-white/70">
                        Set up your Omniscient server
                    </p>
                    <SetupSteps current={step} variant="panel" />
                </div>
            </aside>

            <main className="flex justify-center px-6 py-10 sm:px-10 lg:items-center">
                <div className="flex w-full max-w-md flex-col gap-8">
                    <div className="flex flex-col gap-6 lg:hidden">
                        <div className="flex flex-col gap-1">
                            <div className="flex items-center gap-2 font-medium">
                                <AppLogoIcon className="size-6 fill-current" />
                                Omniscient
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Set up your Omniscient server
                            </p>
                        </div>
                        <SetupSteps current={step} variant="compact" />
                    </div>

                    <header className="flex flex-col gap-2">
                        <h1 className="text-xl font-medium">{title}</h1>
                        <p className="text-sm text-balance text-muted-foreground">
                            {description}
                        </p>
                    </header>

                    {children}
                </div>
            </main>
        </div>
    );
}
