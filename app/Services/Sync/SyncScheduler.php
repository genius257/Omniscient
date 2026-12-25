<?php

namespace App\Services\Sync;

use App\Enums\SyncKind;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use App\Jobs\RunSyncStep;
use App\Models\Library;
use App\Models\SyncRun;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * Decides which libraries are due for a sync (omniscient:sync-scheduled, every minute).
 */
class SyncScheduler
{
    /** Active runs without progress for this long are marked failed. */
    public const int STALE_AFTER_MINUTES = 15;

    /** Active runs without progress for this long get their current step queued again. */
    public const int STRANDED_AFTER_MINUTES = 2;

    public function __construct(
        private readonly Settings $settings,
        private readonly SyncStarter $starter,
    ) {}

    /**
     * Mark runs that stopped making progress (for example after the container restarted) as failed.
     *
     * @return int how many
     */
    public function failStaleRuns(): int
    {
        $stale = SyncRun::query()
            ->active()
            ->where('updated_at', '<', Date::now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->get();

        foreach ($stale as $run) {
            $run->markFailed('The sync stopped responding.');
        }

        return $stale->count();
    }

    /**
     * Queue the current step again of active runs without progress for STRANDED_AFTER_MINUTES, for example when
     * the worker stopped after a step was saved but before the next one was queued (at most once per that
     * time per run). Safe while the step is still queued or running: RunSyncStep only runs a step whose number
     * matches the run's, one at a time.
     *
     * @return int how many
     */
    public function resumeStrandedRuns(): int
    {
        $stranded = SyncRun::query()
            ->active()
            ->where('updated_at', '<', Date::now()->subMinutes(self::STRANDED_AFTER_MINUTES))
            ->get(['id', 'cursor']);
        $resumed = 0;

        foreach ($stranded as $run) {
            if (Cache::add("omniscient:sync:run:{$run->id}:resumed", true, Date::now()->addMinutes(self::STRANDED_AFTER_MINUTES))) {
                RunSyncStep::dispatch($run->id, $run->cursorInt('step'));
                $resumed++;
            }
        }

        return $resumed;
    }

    /**
     * Start every sync that is due.
     *
     * @return list<SyncRun> the started runs
     */
    public function startDue(): array
    {
        $now = Date::now();
        $started = [];

        $libraries = Library::query()->where('sync_enabled', true)->with(['latestSyncRun', 'mediaServer'])->get();

        foreach ($libraries as $library) {
            $kind = $this->dueKind($library, $now);
            $run = $kind === null ? null : $this->starter->start($library, $kind, SyncTrigger::Schedule);

            if ($run !== null) {
                $run->setRelation('library', $library);
                $started[] = $run;
            }
        }

        return $started;
    }

    /**
     * Full when the library was never synced or today's full-sync time (install time zone) has passed since
     * its last full sync; incremental when its last sync is at least one interval old; otherwise null. Nothing
     * is due while a run is active, or within one interval after a failed run (so an unreachable server is
     * not retried every minute).
     */
    public function dueKind(Library $library, CarbonImmutable $now): ?SyncKind
    {
        $latest = $library->latestSyncRun;
        $interval = $this->settings->syncIntervalMinutes();
        $intervalAgo = $now->subMinutes($interval);

        if ($latest !== null && $latest->status->isActive()) {
            return null;
        }

        if ($latest?->status === SyncStatus::Failed && ($latest->finished_at ?? $latest->updated_at)?->isAfter($intervalAgo)) {
            return null;
        }

        if ($library->last_synced_at === null) {
            return SyncKind::Full;
        }

        $fullSyncAt = $now->setTimezone($this->settings->timezone())->setTimeFromTimeString($this->settings->fullSyncTime());

        if ($now->greaterThanOrEqualTo($fullSyncAt) && ($library->last_full_synced_at === null || $library->last_full_synced_at->isBefore($fullSyncAt))) {
            return SyncKind::Full;
        }

        return $library->last_synced_at->lessThanOrEqualTo($intervalAgo) ? SyncKind::Incremental : null;
    }
}
