import type { ComponentProps } from 'react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Role } from '@/types';

export const roleLabels: Record<Role, string> = {
    user: 'User',
    admin: 'Admin',
};

type Props = Omit<ComponentProps<typeof Select>, 'children'> & {
    roles: Role[];
    id?: string;
    className?: string;
    'aria-label'?: string;
};

/**
 * Role picker. Pass `name` + `defaultValue` inside a form, or `value` + `onValueChange` for instant changes.
 */
export default function RoleSelect({
    roles,
    id,
    className,
    'aria-label': ariaLabel,
    ...props
}: Props) {
    return (
        <Select {...props}>
            <SelectTrigger id={id} className={className} aria-label={ariaLabel}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {roles.map((role) => (
                    <SelectItem key={role} value={role}>
                        {roleLabels[role]}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
