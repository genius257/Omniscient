import { Ellipsis, KeyRound, Trash2 } from 'lucide-react';
import { useState } from 'react';
import RemoveUserDialog from '@/components/admin/remove-user-dialog';
import ResetPasswordDialog from '@/components/admin/reset-password-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { AdminUser } from '@/types';

type Props = {
    user: AdminUser;
    passwordRules: string;
};

/**
 * Row actions menu. The dialogs live outside the menu so they stay open after it closes.
 */
export default function UserActions({ user, passwordRules }: Props) {
    const [isResetPasswordOpen, setResetPasswordOpen] = useState(false);
    const [isRemoveOpen, setRemoveOpen] = useState(false);

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="icon">
                        <Ellipsis />
                        <span className="sr-only">Actions for {user.name}</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        onSelect={() => setResetPasswordOpen(true)}
                    >
                        <KeyRound />
                        Reset password
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        disabled={user.isCurrentUser}
                        onSelect={() => setRemoveOpen(true)}
                    >
                        <Trash2 />
                        Remove
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <ResetPasswordDialog
                user={user}
                passwordRules={passwordRules}
                open={isResetPasswordOpen}
                onOpenChange={setResetPasswordOpen}
            />

            <RemoveUserDialog
                user={user}
                open={isRemoveOpen}
                onOpenChange={setRemoveOpen}
            />
        </>
    );
}
