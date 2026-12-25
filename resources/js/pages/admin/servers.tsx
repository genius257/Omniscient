import { Head, Link, usePage } from '@inertiajs/react';
import { CircleAlert, Plus } from 'lucide-react';
import ServerCard from '@/components/admin/servers/server-card';
import Heading from '@/components/heading';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/admin/layout';
import AppLayout from '@/layouts/app-layout';
import { index, link } from '@/routes/admin/servers';
import type { LinkedServer, MinimumRole, Option, ServerStatus } from '@/types';

type Props = {
    servers: LinkedServer[];
    /** Deferred, keyed by server id. */
    statuses?: Record<string, ServerStatus>;
    minimumRoles: Option<MinimumRole>[];
    status?: string;
};

export default function AdminServers({
    servers,
    statuses,
    minimumRoles,
}: Props) {
    const { errors } = usePage().props;

    return (
        <>
            <Head title="Servers" />

            <h1 className="sr-only">Servers</h1>

            <section className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title="Servers"
                        description="Plex servers Omniscient reads from. Omniscient never changes anything on them."
                    />
                    <Button asChild>
                        <Link href={link()}>
                            <Plus />
                            Link server
                        </Link>
                    </Button>
                </div>

                {errors.server && (
                    <Alert variant="destructive">
                        <CircleAlert />
                        <AlertDescription>{errors.server}</AlertDescription>
                    </Alert>
                )}

                {servers.length === 0 ? (
                    <div className="flex flex-col items-center gap-4 rounded-lg border border-dashed px-4 py-10 text-center">
                        <p className="text-sm text-muted-foreground">
                            No servers linked yet. Link a Plex server to start
                            browsing your libraries.
                        </p>
                        <Button asChild>
                            <Link href={link()}>
                                <Plus />
                                Link a Plex server
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <div className="grid gap-4">
                        {servers.map((server) => (
                            <ServerCard
                                key={server.id}
                                server={server}
                                statuses={statuses}
                                minimumRoles={minimumRoles}
                            />
                        ))}
                    </div>
                )}
            </section>
        </>
    );
}

AdminServers.layout = [
    [
        AppLayout,
        {
            breadcrumbs: [
                { title: 'Admin', href: index() },
                { title: 'Servers', href: index() },
            ],
        },
    ],
    AdminLayout,
];
