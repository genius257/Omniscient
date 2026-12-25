<?php

namespace App\Jobs;

use App\Enums\SyncKind;
use App\Enums\SyncTrigger;
use App\Models\Library;
use App\Models\MediaItem;
use App\Services\Sync\IndexWriter;
use App\Services\Sync\SyncStarter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Removes the indexed items of a library whose sync was turned off, a chunk per job (the library row and its
 * settings stay). While it runs no sync of the library starts (SyncStarter checks pending()); when sync was
 * turned on again meanwhile, the purge starts the full sync itself once the last chunk is gone, so a new
 * run never writes rows the purge then deletes.
 */
class PurgeLibraryIndex implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 2000;

    /** Minutes the pending mark lasts without progress (each chunk renews it), in case a purge is lost. */
    private const int PENDING_MINUTES = 15;

    public int $timeout = 75;

    public int $tries = 3;

    public function __construct(public readonly int $libraryId) {}

    /**
     * Mark a purge of the library as pending and queue it.
     */
    public static function start(Library $library): void
    {
        self::markPending($library->id);

        self::dispatch($library->id);
    }

    /**
     * Whether a purge of the library is queued or running.
     */
    public static function pending(Library $library): bool
    {
        return Cache::has(self::pendingKey($library->id));
    }

    public function handle(SyncStarter $starter): void
    {
        $library = Library::query()->find($this->libraryId);

        if ($library === null) {
            Cache::forget(self::pendingKey($this->libraryId));

            return;
        }

        $ids = $library->items()->orderBy('id')->limit(self::CHUNK)->pluck('id')->all();

        if ($ids !== []) {
            foreach (IndexWriter::chunks($ids) as $chunk) {
                MediaItem::query()->whereIn('id', $chunk)->delete();
            }

            self::markPending($this->libraryId);
            self::dispatch($this->libraryId);

            return;
        }

        $library->forceFill(['item_counts' => null])->save();
        $this->finish($starter);
    }

    /**
     * A purge that failed for good no longer holds back syncs; a later full sync removes what it left.
     */
    public function failed(?Throwable $exception): void
    {
        $this->finish(app(SyncStarter::class));
    }

    /**
     * Clear the pending mark, then start the full sync if sync was turned on again meanwhile (read after
     * clearing, so a library turned on at the same moment is started here or by its own request).
     */
    private function finish(SyncStarter $starter): void
    {
        Cache::forget(self::pendingKey($this->libraryId));

        $library = Library::query()->find($this->libraryId);

        if ($library !== null && $library->sync_enabled) {
            $starter->start($library, SyncKind::Full, SyncTrigger::Manual);
        }
    }

    private static function markPending(int $libraryId): void
    {
        Cache::put(self::pendingKey($libraryId), true, now()->addMinutes(self::PENDING_MINUTES));
    }

    private static function pendingKey(int $libraryId): string
    {
        return "omniscient:sync:purge:{$libraryId}";
    }
}
