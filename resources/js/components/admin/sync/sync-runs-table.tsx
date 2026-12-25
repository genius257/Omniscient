import type { ReactNode } from 'react';
import RelativeTime from '@/components/admin/sync/relative-time';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { SyncKind, SyncRun, SyncTrigger } from '@/types';

const numberFormat = new Intl.NumberFormat();

const kindLabels: Record<SyncKind, string> = {
    full: 'Full',
    incremental: 'Incremental',
};

const triggerLabels: Record<SyncTrigger, string> = {
    schedule: 'Scheduled',
    manual: 'Manual',
};

/**
 * "45 s", "3 min 12 s", "1 h 5 min".
 */
function formatDuration(totalSeconds: number): string {
    const seconds = Math.round(totalSeconds);
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);

    if (hours > 0) {
        return `${hours} h ${minutes} min`;
    }

    if (minutes > 0) {
        return `${minutes} min ${seconds % 60} s`;
    }

    return `${seconds} s`;
}

/**
 * The latest sync runs, newest first.
 */
export default function SyncRunsTable({ runs }: { runs: SyncRun[] }) {
    if (runs.length === 0) {
        return (
            <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                No syncs yet.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="border-b bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th className="px-4 py-2 font-medium">Time</th>
                        <th className="px-4 py-2 font-medium">Library</th>
                        <th className="px-4 py-2 font-medium">Kind</th>
                        <th className="px-4 py-2 font-medium">Trigger</th>
                        <th className="px-4 py-2 font-medium">Result</th>
                        <th className="px-4 py-2 font-medium">Duration</th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {runs.map((run) => {
                        const time = run.startedAt ?? run.finishedAt;

                        return (
                            <tr key={run.id}>
                                <td className="px-4 py-2 whitespace-nowrap text-muted-foreground">
                                    {time === null ? (
                                        '—'
                                    ) : (
                                        <RelativeTime value={time} />
                                    )}
                                </td>
                                <td className="px-4 py-2">
                                    <div className="grid gap-0.5">
                                        <span className="font-medium">
                                            {run.libraryTitle}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {run.serverName}
                                        </span>
                                    </div>
                                </td>
                                <td className="px-4 py-2">
                                    {kindLabels[run.kind]}
                                </td>
                                <td className="px-4 py-2">
                                    {triggerLabels[run.trigger]}
                                </td>
                                <td className="px-4 py-2">
                                    <RunResult run={run} />
                                </td>
                                <td className="px-4 py-2 whitespace-nowrap text-muted-foreground tabular-nums">
                                    {run.durationSeconds === null
                                        ? '—'
                                        : formatDuration(run.durationSeconds)}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function RunResult({ run }: { run: SyncRun }) {
    if (run.status === 'queued' || run.status === 'running') {
        return (
            <span className="inline-flex items-center gap-2 whitespace-nowrap text-muted-foreground">
                <Spinner />
                {run.status === 'queued' ? 'Queued' : 'Running'}
            </span>
        );
    }

    if (run.status === 'failed') {
        return (
            <div className="grid max-w-xs gap-1">
                <Badge variant="destructive">Failed</Badge>
                {run.error !== null && (
                    <p className="text-xs break-words text-destructive">
                        {run.error}
                    </p>
                )}
            </div>
        );
    }

    const added = numberFormat.format(run.itemsAdded);
    const updated = numberFormat.format(run.itemsUpdated);
    const removed = numberFormat.format(run.itemsRemoved);

    return (
        <Tooltip>
            <TooltipTrigger className="cursor-default space-x-1.5 whitespace-nowrap tabular-nums">
                <Change
                    count={run.itemsAdded}
                    className="text-emerald-600 dark:text-emerald-400"
                >
                    +{added}
                </Change>
                <Change
                    count={run.itemsUpdated}
                    className="text-amber-600 dark:text-amber-400"
                >
                    ~{updated}
                </Change>
                <Change
                    count={run.itemsRemoved}
                    className="text-red-600 dark:text-red-400"
                >
                    −{removed}
                </Change>
            </TooltipTrigger>
            <TooltipContent>
                {added} added, {updated} updated, {removed} removed
            </TooltipContent>
        </Tooltip>
    );
}

/**
 * One count of a run's result: in its colour when something changed, muted when nothing did.
 */
function Change({
    count,
    className,
    children,
}: {
    count: number;
    className: string;
    children: ReactNode;
}) {
    return (
        <span
            className={
                count > 0
                    ? cn('font-medium', className)
                    : 'text-muted-foreground'
            }
        >
            {children}
        </span>
    );
}
