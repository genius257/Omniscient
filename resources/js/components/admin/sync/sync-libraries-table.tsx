import { Check } from 'lucide-react';
import SyncController from '@/actions/App/Http/Controllers/Admin/SyncController';
import RelativeTime from '@/components/admin/sync/relative-time';
import { startSync } from '@/components/admin/sync/start-sync';
import SyncSplitButton from '@/components/admin/sync/sync-split-button';
import TextLink from '@/components/text-link';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { index as serversIndex } from '@/routes/admin/servers';
import type { ActiveSyncRun, SyncItemCount, SyncLibrary } from '@/types';

const numberFormat = new Intl.NumberFormat();

/**
 * Every linked library with its index size, last sync and sync state.
 */
export default function SyncLibrariesTable({
    libraries,
}: {
    libraries: SyncLibrary[];
}) {
    const syncLibrary = (library: SyncLibrary, full: boolean) =>
        startSync(
            SyncController.storeLibrary.url(library.id),
            full,
            (candidate) => candidate.id === library.id,
        );

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th className="px-4 py-2 font-medium">Server</th>
                        <th className="px-4 py-2 font-medium">Library</th>
                        <th className="px-4 py-2 font-medium">Items</th>
                        <th className="px-4 py-2 font-medium whitespace-nowrap">
                            Last sync
                        </th>
                        <th className="px-4 py-2 font-medium">Status</th>
                        <th className="w-0 px-4 py-2">
                            <span className="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {libraries.map((library) => (
                        <tr
                            key={library.id}
                            className={cn(
                                !library.syncEnabled && 'text-muted-foreground',
                            )}
                        >
                            <td className="px-4 py-2 whitespace-nowrap">
                                {library.serverName}
                            </td>
                            <td className="px-4 py-2">
                                <div className="grid gap-0.5">
                                    <span className="font-medium">
                                        {library.title}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {library.typeLabel}
                                    </span>
                                </div>
                            </td>
                            <td className="px-4 py-2">
                                <ItemCounts counts={library.counts} />
                            </td>
                            <td className="px-4 py-2">
                                <LastSync library={library} />
                            </td>
                            <td className="px-4 py-2">
                                <LibraryStatus library={library} />
                            </td>
                            <td className="px-4 py-2 text-right whitespace-nowrap">
                                {library.syncEnabled ? (
                                    <SyncSplitButton
                                        label="Sync now"
                                        fullLabel="Full sync"
                                        onSync={(full) =>
                                            syncLibrary(library, full)
                                        }
                                        disabled={library.activeRun !== null}
                                        target={library.title}
                                    />
                                ) : (
                                    <TextLink href={serversIndex()}>
                                        Turn on in Servers
                                    </TextLink>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function formatCount(count: SyncItemCount): string {
    return `${numberFormat.format(count.value)} ${count.label.toLowerCase()}`;
}

/**
 * The largest count first ("8,532 episodes"), the others below in small text.
 */
function ItemCounts({ counts }: { counts: SyncItemCount[] }) {
    if (counts.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    const [largest, ...others] = counts.toSorted((a, b) => b.value - a.value);

    return (
        <div className="grid gap-0.5 whitespace-nowrap tabular-nums">
            <span>{formatCount(largest)}</span>
            {others.length > 0 && (
                <span className="text-xs text-muted-foreground">
                    {others.map(formatCount).join(' · ')}
                </span>
            )}
        </div>
    );
}

function LastSync({ library }: { library: SyncLibrary }) {
    if (library.lastSyncedAt === null) {
        return <span className="text-muted-foreground">Never</span>;
    }

    return (
        <div className="grid gap-0.5 whitespace-nowrap">
            <RelativeTime value={library.lastSyncedAt} />
            {library.lastFullSyncedAt !== null && (
                <span className="text-xs text-muted-foreground">
                    Full sync <RelativeTime value={library.lastFullSyncedAt} />
                </span>
            )}
        </div>
    );
}

function LibraryStatus({ library }: { library: SyncLibrary }) {
    if (!library.syncEnabled) {
        return <span className="whitespace-nowrap">Sync off</span>;
    }

    if (library.activeRun !== null) {
        return (
            <ActiveRunStatus run={library.activeRun} title={library.title} />
        );
    }

    if (library.lastError !== null) {
        return (
            <div className="grid max-w-xs gap-1">
                <Badge variant="destructive">Failed</Badge>
                <p className="text-xs break-words text-destructive">
                    {library.lastError}
                </p>
            </div>
        );
    }

    if (library.lastSyncedAt === null) {
        return (
            <span className="whitespace-nowrap text-muted-foreground">
                Not synced yet
            </span>
        );
    }

    return (
        <span className="inline-flex text-emerald-600 dark:text-emerald-500">
            <Check className="size-4" aria-hidden="true" />
            <span className="sr-only">Up to date</span>
        </span>
    );
}

/**
 * Spinner + phase, with a progress bar once the total is known.
 */
function ActiveRunStatus({
    run,
    title,
}: {
    run: ActiveSyncRun;
    title: string;
}) {
    if (run.status === 'queued') {
        return (
            <span className="inline-flex items-center gap-2 whitespace-nowrap text-muted-foreground">
                <Spinner />
                Queued
            </span>
        );
    }

    const percent =
        run.progressTotal !== null && run.progressTotal > 0
            ? Math.min(
                  100,
                  Math.floor((run.progressCurrent / run.progressTotal) * 100),
              )
            : null;

    return (
        <div className="grid min-w-40 gap-1.5">
            <span className="inline-flex items-center gap-2 whitespace-nowrap">
                <Spinner />
                {run.phaseLabel ?? 'Syncing'}
                {percent !== null && (
                    <span className="text-muted-foreground tabular-nums">
                        {percent}%
                    </span>
                )}
            </span>
            {percent !== null && (
                <div
                    role="progressbar"
                    aria-label={`${title} sync progress`}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={percent}
                    className="h-1.5 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className="h-full rounded-full bg-primary transition-[width]"
                        style={{ width: `${percent}%` }}
                    />
                </div>
            )}
        </div>
    );
}
