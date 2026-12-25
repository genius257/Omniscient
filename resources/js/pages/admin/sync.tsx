import { Head, Link, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import SyncLibrariesTable from '@/components/admin/sync/sync-libraries-table';
import SyncRunsTable from '@/components/admin/sync/sync-runs-table';
import SyncScheduleCard from '@/components/admin/sync/sync-schedule-card';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/admin/layout';
import AppLayout from '@/layouts/app-layout';
import { index as serversIndex } from '@/routes/admin/servers';
import { index } from '@/routes/admin/sync';
import type { SyncLibrary, SyncRun, SyncSchedule } from '@/types';

type Props = {
    schedule: SyncSchedule;
    libraries: SyncLibrary[];
    /** The latest 20. */
    runs: SyncRun[];
    status?: string;
};

export default function AdminSync({ schedule, libraries, runs }: Props) {
    const hasActiveRun = libraries.some(
        (library) => library.activeRun !== null,
    );
    const canSyncAll = libraries.some(
        (library) => library.syncEnabled && library.activeRun === null,
    );

    // Refresh progress while a sync is queued or running.
    const { start, stop } = usePoll(
        3000,
        { only: ['libraries', 'runs'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (hasActiveRun) {
            start();
        } else {
            stop();
        }
    }, [hasActiveRun, start, stop]);

    return (
        <>
            <Head title="Sync" />

            <h1 className="sr-only">Sync</h1>

            <div className="space-y-10">
                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title="Sync"
                        description="Omniscient keeps its own index of every library with sync on. Incremental syncs pick up changes; the daily full sync also removes what is gone from the server."
                    />

                    <SyncScheduleCard
                        schedule={schedule}
                        canSyncAll={canSyncAll}
                    />

                    {libraries.length === 0 ? (
                        <div className="flex flex-col items-center gap-4 rounded-lg border border-dashed px-4 py-10 text-center">
                            <p className="text-sm text-muted-foreground">
                                Link a server and turn on sync for its libraries
                                first.
                            </p>
                            <Button asChild variant="outline">
                                <Link href={serversIndex()}>Go to Servers</Link>
                            </Button>
                        </div>
                    ) : (
                        <SyncLibrariesTable libraries={libraries} />
                    )}
                </section>

                <section className="space-y-4">
                    <Heading
                        variant="small"
                        title="Recent runs"
                        description="The latest 20 syncs"
                    />

                    <SyncRunsTable runs={runs} />
                </section>
            </div>
        </>
    );
}

AdminSync.layout = [
    [
        AppLayout,
        {
            breadcrumbs: [
                { title: 'Admin', href: serversIndex() },
                { title: 'Sync', href: index() },
            ],
        },
    ],
    AdminLayout,
];
