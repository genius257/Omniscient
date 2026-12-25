import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { ChevronRight, Film, Library, Music, Tv } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect } from 'react';
import RelativeTime from '@/components/admin/sync/relative-time';
import SyncProgress from '@/components/sync-progress';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes';
import { index as adminServers } from '@/routes/admin/servers';
import { index as adminSync } from '@/routes/admin/sync';
import type { LibraryType, SyncItemCount, SyncProgressState } from '@/types';

type HomeLibrary = {
    id: number;
    title: string;
    type: LibraryType;
    /** The library page. */
    href: string;
    /** Null until the library's first sync finishes. */
    counts: SyncItemCount[] | null;
    activeRun: SyncProgressState | null;
    /** ISO 8601; null before the first sync. */
    lastSyncedAt: string | null;
};

type Props = {
    serverLinked: boolean;
    /** The libraries with sync on that the viewer may see. */
    libraries: HomeLibrary[];
};

const numberFormat = new Intl.NumberFormat();

const libraryIcon: Record<LibraryType, LucideIcon> = {
    movie: Film,
    show: Tv,
    music: Music,
};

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
            'Syncing your libraries for the first time. Their counts appear when each sync is done.';
    } else {
        message = 'Your server is linked, but nothing has been synced yet.';
        action = { label: 'Go to Sync', href: adminSync() };
    }

    const actionButton = auth.isAdmin && action !== null && (
        <Button asChild variant="outline">
            <Link href={action.href}>{action.label}</Link>
        </Button>
    );

    return (
        <>
            <Head title="Home" />

            <h1 className="sr-only">Home</h1>

            {libraries.length === 0 ? (
                <div className="flex flex-1 flex-col items-center justify-center gap-4 p-4 text-center">
                    <Library className="size-10 text-muted-foreground" />
                    <p className="text-muted-foreground">{message}</p>
                    {actionButton}
                </div>
            ) : (
                <div className="flex flex-col gap-4 p-4 md:p-6">
                    {message !== null && (
                        <div className="flex flex-wrap items-center gap-3 rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                            {isSyncing ? (
                                <Spinner className="size-5" />
                            ) : (
                                <Library className="size-5" aria-hidden />
                            )}
                            <p className="min-w-0 flex-1">{message}</p>
                            {actionButton}
                        </div>
                    )}
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(min(380px,100%),1fr))] items-start gap-4">
                        {libraries.map((library) => (
                            <LibraryCard key={library.id} library={library} />
                        ))}
                    </div>
                </div>
            )}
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
 * A library with what it holds, linking to its page: the counts, then the sync filling it now or when it last
 * synced.
 */
function LibraryCard({ library }: { library: HomeLibrary }) {
    const Icon = libraryIcon[library.type];

    return (
        <Link
            href={library.href}
            className="group flex min-w-0 flex-col gap-3.5 rounded-xl border bg-card p-4 text-card-foreground transition-colors hover:border-ring focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        >
            <div className="flex items-center gap-2.5">
                <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-muted">
                    <Icon className="size-4" aria-hidden />
                </span>
                <h2 className="min-w-0 truncate text-[15px] font-semibold">
                    {library.title}
                </h2>
                <ChevronRight
                    className="ml-auto size-4 shrink-0 text-muted-foreground transition-colors group-hover:text-foreground"
                    aria-hidden
                />
            </div>

            {library.counts !== null && (
                <div className="flex flex-wrap gap-x-7 gap-y-2">
                    {library.counts.map((count) => (
                        <div key={count.label}>
                            <div className="text-2xl leading-tight font-semibold tabular-nums">
                                {numberFormat.format(count.value)}
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {count.label.toLowerCase()}
                            </div>
                        </div>
                    ))}
                </div>
            )}

            <div className="text-xs text-muted-foreground">
                {library.activeRun !== null ? (
                    <SyncProgress
                        run={library.activeRun}
                        title={library.title}
                    />
                ) : library.lastSyncedAt !== null ? (
                    <>
                        Synced <RelativeTime value={library.lastSyncedAt} />
                    </>
                ) : (
                    'Not synced yet'
                )}
            </div>
        </Link>
    );
}
