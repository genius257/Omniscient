import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';
import type { ServerStatus } from '@/types';

/**
 * Placeholder while the deferred `statuses` prop loads.
 */
export function ServerStatusSkeleton() {
    return (
        <Skeleton className="h-5 w-24 rounded-md">
            <span className="sr-only">Checking the server…</span>
        </Skeleton>
    );
}

/**
 * "Online · 12 ms" or "Offline", with the reason on its own line below.
 * The parent should be a wrapping flex row so the reason takes the full width (as its last line).
 */
export default function ServerStatusBadge({
    status,
}: {
    status: ServerStatus | undefined;
}) {
    if (status === undefined) {
        return <Badge variant="outline">Status unknown</Badge>;
    }

    return (
        <>
            <Badge variant="outline" className="gap-1.5">
                <span
                    aria-hidden="true"
                    className={cn(
                        'size-1.5 rounded-full',
                        status.online ? 'bg-emerald-500' : 'bg-destructive',
                    )}
                />
                {status.online
                    ? status.latencyMs === null
                        ? 'Online'
                        : `Online · ${status.latencyMs} ms`
                    : 'Offline'}
            </Badge>
            {!status.online && status.error && (
                <p className="order-last basis-full text-xs text-destructive">
                    {status.error}
                </p>
            )}
        </>
    );
}
