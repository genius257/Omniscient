import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { Library } from 'lucide-react';
import { useEffect } from 'react';
import SyncProgress from '@/components/sync-progress';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes';
import { index as adminServers } from '@/routes/admin/servers';
import { index as adminSync } from '@/routes/admin/sync';
import type { SyncItemCount, SyncProgressState } from '@/types';

type HomeLibrary = {
    id: number;
    title: string;
    /** Null until the library's first sync finishes. */
    counts: SyncItemCount[] | null;
    activeRun: SyncProgressState | null;
};

type Props = {
    serverLinked: boolean;
    /** The libraries with sync on that the viewer may see. */
    libraries: HomeLibrary[];
};

const numberFormat = new Intl.NumberFormat();

export default function Home({ serverLinked, libraries }: Props) {
    const { auth } = usePage().props;
    const isSyncing = libraries.some((library) => library.activeRun !== null);
    const hasSynced = libraries.some((library) => library.counts !== null);
    const awaitsFirstSync = libraries.length > 0 && !hasSynced && !isSyncing;

    // Follow a running sync closely; while the libraries wait for their first sync (the schedule starts it),
    // look now and then so its progress shows up without a reload.
    const { start: startFastPoll, stop: stopFastPoll } = usePoll(
        3000,
        { only: ['libraries'] },
        { autoStart: false },
    );
    const { start: startSlowPoll, stop: stopSlowPoll } = usePoll(
        15000,
        { only: ['libraries'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (isSyncing) {
            startFastPoll();
        } else {
            stopFastPoll();
        }

        if (awaitsFirstSync) {
            startSlowPoll();
        } else {
            stopSlowPoll();
        }
    }, [
        isSyncing,
        awaitsFirstSync,
        startFastPoll,
        stopFastPoll,
        startSlowPoll,
        stopSlowPoll,
    ]);

    let message: string | null;
    let action: { label: string; href: ReturnType<typeof home> } | null = null;

    if (!serverLinked) {
        message = 'Your libraries will appear here once a server is linked.';
        action = { label: 'Link a Plex server', href: adminServers() };
    } else if (libraries.length === 0) {
        message = 'Your server is linked, but no libraries are synced yet.';
        action = { label: 'Choose libraries', href: adminServers() };
    } else if (hasSynced) {
        message = null;
    } else if (isSyncing) {
        message =
            'Syncing your libraries. They will appear here when the first sync is done.';
    } else {
        message = 'Your server is linked, but nothing has been synced yet.';
        action = { label: 'Go to Sync', href: adminSync() };
    }

    return (
        <>
            <Head title="Home" />

            <h1 className="sr-only">Home</h1>

            <div className="flex flex-1 flex-col items-center justify-center gap-4 p-4 text-center">
                {isSyncing && !hasSynced ? (
                    <Spinner className="size-10 text-muted-foreground" />
                ) : (
                    <Library className="size-10 text-muted-foreground" />
                )}
                {message !== null && (
                    <p className="text-muted-foreground">{message}</p>
                )}
                {libraries.length > 0 && <LibraryList libraries={libraries} />}
                {auth.isAdmin && action !== null && (
                    <Button asChild variant="outline">
                        <Link href={action.href}>{action.label}</Link>
                    </Button>
                )}
            </div>
        </>
    );
}

Home.layout = {
    breadcrumbs: [
        {
            title: 'Home',
            href: home(),
        },
    ],
};

/**
 * Each library with what it holds, or the sync filling it now.
 */
function LibraryList({ libraries }: { libraries: HomeLibrary[] }) {
    return (
        <ul className="w-full max-w-lg divide-y rounded-lg border text-left text-sm">
            {libraries.map((library) => (
                <li
                    key={library.id}
                    className="flex items-center justify-between gap-4 px-4 py-3"
                >
                    <span className="font-medium">{library.title}</span>
                    <div className="text-right text-muted-foreground">
                        {library.activeRun !== null ? (
                            <SyncProgress
                                run={library.activeRun}
                                title={library.title}
                            />
                        ) : library.counts === null ? (
                            'Not synced yet'
                        ) : (
                            <span className="tabular-nums">
                                {library.counts
                                    .map(
                                        (count) =>
                                            `${numberFormat.format(count.value)} ${count.label.toLowerCase()}`,
                                    )
                                    .join(' · ')}
                            </span>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}
