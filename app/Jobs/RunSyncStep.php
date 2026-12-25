<?php

namespace App\Jobs;

use App\Contracts\MediaServerException;
use App\Models\SyncRun;
use App\Services\Sync\LibrarySync;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * One step of a sync run (one list request or a few concurrent details requests, plus database work), then the
 * next step is queued.
 *
 * The job carries the step number it expects (`cursor.step` of the run) and runs under a per-run lock, so a
 * duplicate or redelivered job, or one queued again for a stalled run (SyncScheduler), never runs a step twice
 * or two steps at once: it exits quietly when the number no longer matches.
 * A failed attempt is retried from the run's saved cursor; when every attempt failed, the run is marked
 * failed and the library's last sync stays as it was.
 */
class RunSyncStep implements ShouldQueue
{
    use Queueable;

    /** Seconds: server requests of at most 30 s (concurrent) plus database work, below the queue's retry_after (90 s). */
    public int $timeout = 75;

    public int $tries = 3;

    /**
     * Seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [10, 30];

    /** Seconds the per-run lock lasts if a worker dies holding it: longer than a step may take. */
    private const int LOCK_SECONDS = 80;

    /** Seconds to wait for another job of the same run to finish its step before giving up quietly. */
    private const int LOCK_WAIT_SECONDS = 5;

    public function __construct(
        public readonly int $syncRunId,
        public readonly int $step,
    ) {}

    public function handle(LibrarySync $sync): void
    {
        try {
            $next = Cache::lock("omniscient:sync:run:{$this->syncRunId}", self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, fn (): ?int => $this->runStep($sync));
        } catch (LockTimeoutException) {
            return;
        }

        if (is_int($next)) {
            self::dispatch($this->syncRunId, $next);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $run = SyncRun::query()->with('library.mediaServer')->find($this->syncRunId);

        if ($run === null || $run->cursorInt('step') !== $this->step) {
            return;
        }

        $activity = $run->phaseLabel();

        $run->markFailed(match (true) {
            $exception instanceof MediaServerException && $activity !== null => __('Could not read from :server while :activity: :reason', [
                'server' => $run->library->mediaServer->name,
                'activity' => lcfirst($activity),
                'reason' => $exception->getMessage(),
            ]),
            $exception instanceof MediaServerException => __('Could not read from :server: :reason', [
                'server' => $run->library->mediaServer->name,
                'reason' => $exception->getMessage(),
            ]),
            $exception instanceof TimeoutExceededException, $exception instanceof MaxAttemptsExceededException => __('A sync step took too long or stopped unexpectedly.'),
            default => __('The sync stopped because of an unexpected error. The log has the details.'),
        });
    }

    /**
     * @return int|null the step number of the next step, or null when none follows (or this job is stale)
     */
    private function runStep(LibrarySync $sync): ?int
    {
        $run = SyncRun::query()->with('library.mediaServer')->find($this->syncRunId);

        if ($run === null || ! $run->status->isActive() || $run->cursorInt('step') !== $this->step) {
            return null;
        }

        return $sync->step($run) ? $run->cursorInt('step') : null;
    }
}
