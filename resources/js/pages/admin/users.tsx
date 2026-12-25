import { Head } from '@inertiajs/react';
import { Info } from 'lucide-react';
import AddUserDialog from '@/components/admin/add-user-dialog';
import InviteDialog from '@/components/admin/invite-dialog';
import InviteLinkDialog from '@/components/admin/invite-link-dialog';
import InvitesTable from '@/components/admin/invites-table';
import UsersTable from '@/components/admin/users-table';
import Heading from '@/components/heading';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import AdminLayout from '@/layouts/admin/layout';
import AppLayout from '@/layouts/app-layout';
import { index as serversIndex } from '@/routes/admin/servers';
import { edit as editSettings } from '@/routes/admin/settings';
import { index } from '@/routes/admin/users';
import type { AdminUser, PendingInvite, RegistrationMode, Role } from '@/types';

type Props = {
    users: AdminUser[];
    invites: PendingInvite[];
    roles: Role[];
    registrationMode: RegistrationMode;
    inviteUrl: string | null;
    passwordRules: string;
};

export default function AdminUsers({
    users,
    invites,
    roles,
    registrationMode,
    inviteUrl,
    passwordRules,
}: Props) {
    return (
        <>
            <Head title="Users" />

            <h1 className="sr-only">Users and invites</h1>

            <div className="space-y-10">
                <section className="space-y-4">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <Heading
                            variant="small"
                            title="Users"
                            description="People who can sign in to Omniscient"
                        />
                        <div className="flex gap-2">
                            <InviteDialog roles={roles} />
                            <AddUserDialog
                                roles={roles}
                                passwordRules={passwordRules}
                            />
                        </div>
                    </div>

                    <RegistrationModeNote registrationMode={registrationMode} />

                    <UsersTable
                        users={users}
                        roles={roles}
                        passwordRules={passwordRules}
                    />
                </section>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title="Pending invites"
                        description="Invite links that have not been used and have not expired"
                    />

                    <InvitesTable invites={invites} />
                </section>
            </div>

            <InviteLinkDialog inviteUrl={inviteUrl} />
        </>
    );
}

function RegistrationModeNote({
    registrationMode,
}: {
    registrationMode: RegistrationMode;
}) {
    if (registrationMode === 'invite') {
        return null;
    }

    return (
        <Alert>
            <Info />
            <AlertDescription>
                {registrationMode === 'closed' ? (
                    <p>
                        Registration is closed: invite links cannot be used. Add
                        users directly, or change the registration mode in{' '}
                        <TextLink href={editSettings()}>Settings</TextLink>.
                    </p>
                ) : (
                    <p>
                        Anyone can register; invites still let you pick the
                        role.
                    </p>
                )}
            </AlertDescription>
        </Alert>
    );
}

AdminUsers.layout = [
    [
        AppLayout,
        {
            breadcrumbs: [
                { title: 'Admin', href: serversIndex() },
                { title: 'Users', href: index() },
            ],
        },
    ],
    AdminLayout,
];
