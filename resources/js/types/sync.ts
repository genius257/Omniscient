import type { LibraryType, Option } from '@/types/servers';

export type SyncKind = 'full' | 'incremental';

export type SyncTrigger = 'schedule' | 'manual';

export type SyncRunStatus = 'queued' | 'running' | 'completed' | 'failed';

export type SyncSchedule = {
    intervalMinutes: number;
    /** e.g. `{ value: 15, label: 'Every 15 minutes' }` ... "Once a day". */
    intervals: Option<number>[];
    /** "HH:MM" in the install time zone. */
    fullSyncTime: string;
    /** The install time zone, e.g. "Europe/Copenhagen". */
    timezone: string;
};

/**
 * One kind of item in a library's index, e.g. `{ label: 'Episodes', value: 8532 }`.
 */
export type SyncItemCount = { label: string; value: number };

/**
 * What a queued or running sync is doing now.
 */
export type SyncProgressState = {
    status: Extract<SyncRunStatus, 'queued' | 'running'>;
    phaseLabel: string | null;
    progressCurrent: number;
    /** Null while the total is not known yet. */
    progressTotal: number | null;
};

export type ActiveSyncRun = SyncProgressState & {
    id: number;
    kind: SyncKind;
    startedAt: string | null;
};

export type SyncLibrary = {
    id: number;
    title: string;
    type: LibraryType;
    typeLabel: string;
    serverName: string;
    syncEnabled: boolean;
    counts: SyncItemCount[];
    lastSyncedAt: string | null;
    lastFullSyncedAt: string | null;
    activeRun: ActiveSyncRun | null;
    /** Set when the latest run failed. */
    lastError: string | null;
};

export type SyncRun = {
    id: number;
    libraryTitle: string;
    serverName: string;
    kind: SyncKind;
    trigger: SyncTrigger;
    status: SyncRunStatus;
    itemsAdded: number;
    itemsUpdated: number;
    itemsRemoved: number;
    error: string | null;
    startedAt: string | null;
    finishedAt: string | null;
    durationSeconds: number | null;
};
