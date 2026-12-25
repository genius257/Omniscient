import { Deferred } from '@inertiajs/react';
import ServerActions from '@/components/admin/servers/server-actions';
import { serverDetails } from '@/components/admin/servers/server-details';
import ServerLibrariesTable from '@/components/admin/servers/server-libraries-table';
import ServerStatusBadge, {
    ServerStatusSkeleton,
} from '@/components/admin/servers/server-status-badge';
import RelativeTime from '@/components/admin/sync/relative-time';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import type { LinkedServer, MinimumRole, Option, ServerStatus } from '@/types';

type Props = {
    server: LinkedServer;
    /** Deferred: undefined until loaded. */
    statuses: Record<string, ServerStatus> | undefined;
    minimumRoles: Option<MinimumRole>[];
};

export default function ServerCard({ server, statuses, minimumRoles }: Props) {
    const details = serverDetails(server);

    return (
        <Card className="gap-4 py-4">
            <div className="flex items-start justify-between gap-4 px-4">
                <div className="grid min-w-0 gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-medium">{server.name}</h3>
                        {server.owned === false && (
                            <Badge variant="secondary">Shared with you</Badge>
                        )}
                        <Deferred
                            data="statuses"
                            fallback={<ServerStatusSkeleton />}
                            rescue={<ServerStatusBadge status={undefined} />}
                        >
                            <ServerStatusBadge
                                status={statuses?.[String(server.id)]}
                            />
                        </Deferred>
                        <span className="text-xs text-muted-foreground">
                            {server.lastSyncedAt === null ? (
                                'Not synced yet'
                            ) : (
                                <>
                                    Synced{' '}
                                    <RelativeTime value={server.lastSyncedAt} />
                                </>
                            )}
                        </span>
                    </div>
                    {details !== '' && (
                        <p className="text-sm text-muted-foreground">
                            {details}
                        </p>
                    )}
                    <p
                        className="truncate font-mono text-xs text-muted-foreground"
                        title={server.address}
                    >
                        {server.address}
                    </p>
                </div>

                <ServerActions server={server} />
            </div>

            <div className="grid gap-2 px-4">
                <ServerLibrariesTable
                    libraries={server.libraries}
                    minimumRoles={minimumRoles}
                />
                {server.libraries.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Minimum role: who can see this library. Guest = anyone
                        who can browse.
                    </p>
                )}
            </div>
        </Card>
    );
}
