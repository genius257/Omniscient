import type { ComponentProps } from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { MinimumRole, Option } from '@/types';

type Props = Omit<ComponentProps<typeof Select>, 'children'> & {
    options: Option<MinimumRole>[];
    id?: string;
    className?: string;
    size?: 'sm' | 'default';
    'aria-label'?: string;
};

/**
 * Picks who can see a library. Pass `value` + `onValueChange`; the options come from the backend.
 */
export default function MinimumRoleSelect({
    options,
    id,
    className,
    size = 'sm',
    'aria-label': ariaLabel,
    ...props
}: Props) {
    return (
        <Select {...props}>
            <SelectTrigger
                id={id}
                size={size}
                className={className}
                aria-label={ariaLabel}
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
