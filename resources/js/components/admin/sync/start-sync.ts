import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import type { ActiveSyncRun, SyncLibrary } from '@/types';

/**
 * POST a sync request. The libraries it covers show as queued right away; the server's answer replaces that.
 */
export function startSync(
    url: string,
    full: boolean,
    covers: (library: SyncLibrary) => boolean,
): void {
    const queuedRun: ActiveSyncRun = {
        id: 0,
        kind: full ? 'full' : 'incremental',
        status: 'queued',
        phaseLabel: null,
        progressCurrent: 0,
        progressTotal: null,
        startedAt: null,
    };

    router
        .optimistic<{ libraries: SyncLibrary[] }>((props) => ({
            libraries: props.libraries.map((library) =>
                library.syncEnabled &&
                library.activeRun === null &&
                covers(library)
                    ? { ...library, activeRun: queuedRun }
                    : library,
            ),
        }))
        .post(url, full ? { full: 1 } : {}, {
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    Object.values(errors)[0] ??
                        'The sync could not be started.',
                ),
        });
}
