import { Link, router } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { index as diagnosticsIndex } from '@/routes/admin/diagnostics';
import { index as serversIndex } from '@/routes/admin/servers';
import { edit as editSettings } from '@/routes/admin/settings';
import { index as usersIndex } from '@/routes/admin/users';
import type { NavItem } from '@/types';

const tabs: NavItem[] = [
    {
        title: 'Servers',
        href: serversIndex(),
    },
    {
        title: 'Users',
        href: usersIndex(),
    },
    {
        title: 'Settings',
        href: editSettings(),
    },
    {
        title: 'Diagnostics',
        href: diagnosticsIndex(),
    },
];

/**
 * Messages for the `status` values the admin controllers flash after an action.
 */
const statusMessages: Record<string, string> = {
    'user-created': 'User added.',
    'role-updated': 'Role updated.',
    'password-reset': 'Password reset.',
    'user-removed': 'User removed.',
    'invite-revoked': 'Invite revoked.',
    'settings-saved': 'Settings saved.',
    'server-linked': 'Server linked.',
    'server-updated': 'Server updated.',
    'server-removed': 'Server unlinked.',
    'libraries-refreshed': 'Libraries refreshed.',
    'library-updated': 'Library updated.',
};

export default function AdminLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    useEffect(
        () =>
            router.on('success', (event) => {
                const status = event.detail.page.props.status;

                if (typeof status === 'string' && status in statusMessages) {
                    toast.success(statusMessages[status]);
                }
            }),
        [],
    );

    return (
        <div className="px-4 py-6">
            <Heading title="Admin" />

            <nav
                className="-mt-4 mb-6 flex flex-wrap gap-1 border-b"
                aria-label="Admin"
            >
                {tabs.map((tab) => {
                    const isActive = isCurrentOrParentUrl(tab.href);

                    return (
                        <Link
                            key={toUrl(tab.href)}
                            href={tab.href}
                            prefetch
                            aria-current={isActive ? 'page' : undefined}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors',
                                isActive
                                    ? 'border-foreground text-foreground'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.title}
                        </Link>
                    );
                })}
            </nav>

            {children}
        </div>
    );
}
