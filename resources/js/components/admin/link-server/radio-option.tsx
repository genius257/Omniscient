import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    name: string;
    value: string;
    defaultChecked?: boolean;
    disabled?: boolean;
    required?: boolean;
    className?: string;
    children: ReactNode;
};

/**
 * One choice in a radio list, drawn as a bordered row. Uses a native radio input so it posts with the form.
 */
export default function RadioOption({
    name,
    value,
    defaultChecked,
    disabled,
    required,
    className,
    children,
}: Props) {
    return (
        <label
            className={cn(
                'flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors hover:bg-accent/50 has-checked:border-primary has-checked:bg-accent/40 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50 has-disabled:cursor-not-allowed has-disabled:opacity-60 has-disabled:hover:bg-transparent',
                className,
            )}
        >
            <input
                type="radio"
                name={name}
                value={value}
                defaultChecked={defaultChecked}
                disabled={disabled}
                required={required}
                className="mt-0.5 size-4 shrink-0 accent-primary outline-none"
            />
            <span className="grid min-w-0 flex-1 gap-1">{children}</span>
        </label>
    );
}
