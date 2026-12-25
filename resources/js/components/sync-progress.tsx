import { Spinner } from '@/components/ui/spinner';
import type { SyncProgressState } from '@/types';

/**
 * Spinner + phase, with a progress bar once the total is known.
 */
export default function SyncProgress({
    run,
    title,
}: {
    run: SyncProgressState;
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
