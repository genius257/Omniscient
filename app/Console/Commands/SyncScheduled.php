<?php

namespace App\Console\Commands;

use App\Enums\SyncKind;
use App\Services\Sync\SyncScheduler;
use Illuminate\Console\Command;

/**
 * Runs every minute from the scheduler (routes/console.php): marks stalled runs failed, queues the current
 * step of runs that stopped moving again, and starts the incremental and nightly full syncs that are due
 * (Admin › Sync sets the schedule).
 */
class SyncScheduled extends Command
{
    protected $signature = 'omniscient:sync-scheduled';

    protected $description = 'Start the library syncs that are due by the schedule';

    public function handle(SyncScheduler $scheduler): int
    {
        $stale = $scheduler->failStaleRuns();

        if ($stale > 0) {
            $this->components->warn(trans_choice('Marked :count stalled sync as failed.|Marked :count stalled syncs as failed.', $stale));
        }

        $scheduler->resumeStrandedRuns();

        foreach ($scheduler->startDue() as $run) {
            $this->components->info(__($run->kind === SyncKind::Full ? 'Queued a full sync of :library (:server).' : 'Queued an incremental sync of :library (:server).', [
                'library' => $run->library->title,
                'server' => $run->library->mediaServer->name,
            ]));
        }

        return self::SUCCESS;
    }
}
