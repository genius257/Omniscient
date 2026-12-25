<?php

namespace App\Services\Sync;

use App\Enums\SyncKind;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use App\Jobs\PurgeLibraryIndex;
use App\Jobs\RunSyncStep;
use App\Models\Library;
use App\Models\SyncRun;
use Illuminate\Support\Facades\Cache;

/**
 * Queues syncs, at most one active run per library, and none while the library's index is being purged.
 */
class SyncStarter
{
    /**
     * Queue a sync of the library and return its run, or null when one is already queued or running, or its
     * index is being purged (the purge then starts a full sync itself if sync is on). A library that was never
     * synced always gets a full sync.
     */
    public function start(Library $library, SyncKind $kind, SyncTrigger $trigger): ?SyncRun
    {
        if (PurgeLibraryIndex::pending($library)) {
            return null;
        }

        if ($library->last_synced_at === null) {
            $kind = SyncKind::Full;
        }

        $run = Cache::lock("omniscient:sync:library:{$library->id}", 10)->get(
            fn (): ?SyncRun => $library->syncRuns()->active()->exists() ? null : $library->syncRuns()->create([
                'kind' => $kind,
                'trigger' => $trigger,
                'status' => SyncStatus::Queued,
            ]),
        );

        if (! $run instanceof SyncRun) {
            return null;
        }

        RunSyncStep::dispatch($run->id, $run->cursorInt('step'));

        return $run;
    }
}
