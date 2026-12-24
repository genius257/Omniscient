import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import RoleSelect from '@/components/admin/role-select';
import UserActions from '@/components/admin/user-actions';
import { Badge } from '@/components/ui/badge';
import type { AdminUser, Role } from '@/types';

type Props = {
    users: AdminUser[];
    roles: Role[];
    passwordRules: string;
};

export default function UsersTable({ users, roles, passwordRules }: Props) {
    const [updatingUserId, setUpdatingUserId] = useState<number | null>(null);

    const changeRole = (user: AdminUser, role: string) => {
        router.patch(
            UserController.updateRole.url(user.id),
            { role },
            {
                preserveScroll: true,
                onStart: () => setUpdatingUserId(user.id),
                onFinish: () => setUpdatingUserId(null),
                onError: (errors) =>
                    toast.error(
                        errors.role ?? 'The role could not be changed.',
                    ),
            },
        );
    };

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th className="px-4 py-2 font-medium">Name</th>
                        <th className="px-4 py-2 font-medium">Email</th>
                        <th className="px-4 py-2 font-medium">Role</th>
                        <th className="w-0 px-4 py-2">
                            <span className="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {users.map((user) => (
                        <tr key={user.id}>
                            <td className="px-4 py-2 font-medium">
                                <span className="flex items-center gap-2">
                                    {user.name}
                                    {user.isCurrentUser && (
                                        <Badge variant="secondary">You</Badge>
                                    )}
                                </span>
                            </td>
                            <td className="px-4 py-2 text-muted-foreground">
                                {user.email}
                            </td>
                            <td className="px-4 py-2">
                                <RoleSelect
                                    value={user.role}
                                    onValueChange={(role) =>
                                        changeRole(user, role)
                                    }
                                    disabled={
                                        user.isCurrentUser ||
                                        updatingUserId === user.id
                                    }
                                    roles={roles}
                                    aria-label={`Role for ${user.name}`}
                                    className="w-28"
                                />
                            </td>
                            <td className="px-4 py-2 text-right">
                                <UserActions
                                    user={user}
                                    passwordRules={passwordRules}
                                />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
