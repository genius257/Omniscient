import { Form } from '@inertiajs/react';
import InviteController from '@/actions/App/Http/Controllers/Admin/InviteController';
import { roleLabels } from '@/components/admin/role-select';
import { Button } from '@/components/ui/button';
import type { PendingInvite } from '@/types';

const dateFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

type Props = {
    invites: PendingInvite[];
};

export default function InvitesTable({ invites }: Props) {
    if (invites.length === 0) {
        return (
            <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                No pending invites.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th className="px-4 py-2 font-medium">Role</th>
                        <th className="px-4 py-2 font-medium">Expires</th>
                        <th className="w-0 px-4 py-2">
                            <span className="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {invites.map((invite) => (
                        <tr key={invite.id}>
                            <td className="px-4 py-2">
                                {roleLabels[invite.role]}
                            </td>
                            <td className="px-4 py-2 text-muted-foreground">
                                <time dateTime={invite.expiresAt}>
                                    {dateFormat.format(
                                        new Date(invite.expiresAt),
                                    )}
                                </time>
                            </td>
                            <td className="px-4 py-2 text-right">
                                <Form
                                    {...InviteController.destroy.form(
                                        invite.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="ghost"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            Revoke
                                        </Button>
                                    )}
                                </Form>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
