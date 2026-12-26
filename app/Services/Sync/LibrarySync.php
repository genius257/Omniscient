<?php

namespace App\Services\Sync;

use App\Contracts\MediaServerException;
use App\Contracts\ServerItem;
use App\Enums\MediaItemType;
use App\Enums\SyncKind;
use App\Enums\SyncPhase;
use App\Enums\SyncStatus;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\SyncRun;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Advances a sync run one short step at a time (one list request or a few concurrent details requests, then
 * database work), so a queue worker with a short timeout can run syncs of any size and a crash resumes from
 * the saved cursor.
 *
 * Phases: listing (each item type, parents first, a page per step; incremental runs only ask for items
 * changed since the last sync), details (concurrent batches of items flagged `needs_details`, see
 * MediaItemType::readsDetails()), sweep (full runs: check the items this run did not list and remove those the
 * server no longer has) and finish (add up every item's file sizes, see TotalSizes, then record the sync on the
 * library).
 *
 * Every step's database work runs in one transaction that first locks the run and checks it may still write
 * (see write()). Each saved position carries a step number (`cursor.step`) that RunSyncStep matches, so a
 * duplicate or redelivered job never runs a step twice.
 */
class LibrarySync
{
    /** Incremental runs ask for changes since the last sync started, minus this margin. */
    public const int CHANGE_MARGIN_MINUTES = 5;

    /** Bounds of the listing page size setting. */
    public const int MIN_PAGE_SIZE = 50;

    public const int MAX_PAGE_SIZE = 1000;

    /**
     * Each listing page after the first starts this many items early, so an item that moves up while the
     * list is paged (for example after a deletion) is not skipped.
     */
    public const int PAGE_OVERLAP = 10;

    /** Bounds of the details batch size setting. */
    public const int MIN_DETAILS_BATCH_SIZE = 10;

    public const int MAX_DETAILS_BATCH_SIZE = 100;

    /**
     * Details requests a step runs at once. Each takes at most PlexHttp::SYNC_TIMEOUT (30 s) and they run
     * concurrently, so a step stays inside RunSyncStep's 75 s.
     */
    public const int DETAILS_CONCURRENCY = 4;

    /**
     * Seconds a finish step keeps adding up sizes (a short transaction per chunk) before the next step takes
     * over, well inside RunSyncStep's 75 s.
     */
    public const int FINISH_STEP_SECONDS = 20;

    public function __construct(private readonly IndexWriter $writer, private readonly TotalSizes $totals) {}

    /**
     * Items per listing request (setting `omniscient.sync.page_size`, default 500, kept within 50 to 1000).
     */
    public static function pageSize(): int
    {
        return min(self::MAX_PAGE_SIZE, max(self::MIN_PAGE_SIZE, config()->integer('omniscient.sync.page_size', 500)));
    }

    /**
     * Items per details request (setting `omniscient.sync.details_batch_size`, default 50, kept within 10 to
     * 100).
     *
     * @return int<10, 100>
     */
    public static function detailsBatchSize(): int
    {
        return min(self::MAX_DETAILS_BATCH_SIZE, max(self::MIN_DETAILS_BATCH_SIZE, config()->integer('omniscient.sync.details_batch_size', 50)));
    }

    /**
     * Items a details or sweep step reads: one batch per concurrent request.
     */
    public static function detailsPerStep(): int
    {
        return self::detailsBatchSize() * self::DETAILS_CONCURRENCY;
    }

    /**
     * Do the next step of an active run and save its progress. When another step follows, the run's step
     * number (`cursor.step`) has gone up by one.
     *
     * @return bool whether another step follows
     *
     * @throws MediaServerException when the server cannot be read (the step can be retried)
     */
    public function step(SyncRun $run): bool
    {
        $library = $run->library;

        if (! $library->sync_enabled) {
            $run->markFailed('Sync was turned off for this library.');

            return false;
        }

        if ($run->status === SyncStatus::Queued || $run->phase === null) {
            $started = $this->write($run, fn (): bool => $run->forceFill([
                'status' => SyncStatus::Running,
                'started_at' => $run->started_at ?? Date::now(),
                'phase' => SyncPhase::Listing,
                'cursor' => ['type' => MediaItemType::forLibrary($library->type)[0]->value, 'offset' => 0, 'step' => $run->cursorInt('step')],
                'progress_current' => 0,
                'progress_total' => null,
            ])->save());

            if (! $started) {
                return false;
            }
        }

        return match ($run->phase) {
            SyncPhase::Listing => $this->listStep($run, $library),
            SyncPhase::Details => $this->detailsStep($run, $library),
            SyncPhase::Sweep => $this->sweepStep($run, $library),
            SyncPhase::Finish, null => $this->finishStep($run, $library),
        };
    }

    /**
     * Read one page of the current item type and write it. Pages after the first start PAGE_OVERLAP items
     * before where the last one ended.
     */
    private function listStep(SyncRun $run, Library $library): bool
    {
        $types = MediaItemType::forLibrary($library->type);
        $type = MediaItemType::tryFrom($run->cursorString('type') ?? '');
        $type = in_array($type, $types, true) ? $type : $types[0];
        $offset = $run->cursorInt('offset');
        $start = max(0, $offset - self::PAGE_OVERLAP);
        $pageSize = self::pageSize();
        $changedSince = $run->kind === SyncKind::Incremental
            ? $library->last_synced_at?->subMinutes(self::CHANGE_MARGIN_MINUTES)
            : null;

        $page = $library->mediaServer->type->client()->items($library->mediaServer, $library->key, $type, $start, $pageSize, $changedSince);

        return $this->write($run, function () use ($run, $library, $types, $type, $offset, $start, $pageSize, $page): bool {
            $counts = $this->writer->writeListed($library, $run, $type, $page->items);
            $run->items_added += $counts['added'];
            $run->items_updated += $counts['updated'];

            $next = $start + $page->received;
            $morePages = $next > $offset && ($page->total !== null ? $next < $page->total : $page->received >= $pageSize);
            $nextType = $types[array_search($type, $types, true) + 1] ?? null;

            if ($morePages) {
                $this->advance($run, ['type' => $type->value, 'offset' => $next], ['progress_current' => $next, 'progress_total' => $page->total]);
            } elseif ($nextType !== null) {
                $this->advance($run, ['type' => $nextType->value, 'offset' => 0], ['progress_current' => 0, 'progress_total' => null]);
            } else {
                return $this->enterDetails($run, $library);
            }

            return true;
        });
    }

    /**
     * Read full details of the next flagged items (new or changed movies, shows, episodes, artists, albums,
     * tracks). The whole batch is unflagged, also items the server did not return (a full sync's sweep checks
     * those).
     */
    private function detailsStep(SyncRun $run, Library $library): bool
    {
        $batch = $this->needingDetails($library)
            ->where('id', '>', $run->cursorInt('after'))
            ->orderBy('id')
            ->limit(self::detailsPerStep())
            ->get(['id', 'rating_key']);

        if ($batch->isEmpty()) {
            return $this->write($run, fn (): bool => $this->enterSweep($run, $library));
        }

        $readAt = Date::now();
        $items = $this->details($library, $batch);

        return $this->write($run, function () use ($run, $library, $batch, $items, $readAt): bool {
            $this->writer->writeDetails($library, $run, $items, $readAt);

            foreach (IndexWriter::chunks($batch->modelKeys()) as $ids) {
                MediaItem::query()->whereIn('id', $ids)->update(['needs_details' => false]);
            }

            $this->advance($run, ['after' => $batch->last()->id], ['progress_current' => $run->progress_current + $batch->count()]);

            return true;
        });
    }

    /**
     * Check the next items this (full) run did not list. Plex lists can shift while they are paged, so an item
     * can slip past a page while others are deleted: items the server still has are kept and updated from its
     * answer; only items it no longer knows are removed (their versions, parts, streams, IDs and tags go with
     * them).
     */
    private function sweepStep(SyncRun $run, Library $library): bool
    {
        $batch = $this->unseen($run, $library)
            ->where('id', '>', $run->cursorInt('after'))
            ->orderBy('id')
            ->limit(self::detailsPerStep())
            ->get(['id', 'rating_key']);

        if ($batch->isEmpty()) {
            return $this->write($run, fn (): bool => $this->enterFinish($run, $library));
        }

        $readAt = Date::now();
        $items = $this->details($library, $batch);

        return $this->write($run, function () use ($run, $library, $batch, $items, $readAt): bool {
            $this->writer->writeDetails($library, $run, $items, $readAt);
            $removed = 0;

            foreach (IndexWriter::chunks($batch->modelKeys()) as $ids) {
                $removed += $this->unseen($run, $library)->whereIn('id', $ids)->delete();
            }

            $this->advance($run, ['after' => $batch->last()->id], [
                'items_removed' => $run->items_removed + $removed,
                'progress_current' => $run->progress_current + $batch->count(),
            ]);

            return true;
        });
    }

    /**
     * Add up the file sizes of the library's next chunks of items, each chunk in its own transaction, for up to
     * FINISH_STEP_SECONDS; after the last chunk, record the sync. Totals cover the whole library on every run
     * (full and incremental), so they follow changed, added and removed files.
     */
    private function finishStep(SyncRun $run, Library $library): bool
    {
        $until = hrtime(true) + self::FINISH_STEP_SECONDS * 1_000_000_000;

        do {
            $more = $this->write($run, function () use ($run, $library): bool {
                $chunk = $this->totals->refreshChunk($library, $run->cursorString('after_key') ?? '');

                if ($chunk === null) {
                    return $this->finish($run, $library);
                }

                $this->advance($run, ['after_key' => $chunk['last']], ['progress_current' => $run->progress_current + $chunk['read']]);

                return true;
            });
        } while ($more && hrtime(true) < $until);

        return $more;
    }

    /**
     * Full details of the given items from the server, in concurrent requests.
     *
     * @param  Collection<int, MediaItem>  $batch
     * @return list<ServerItem>
     */
    private function details(Library $library, Collection $batch): array
    {
        return $library->mediaServer->type->client()->itemDetails(
            $library->mediaServer,
            array_values($batch->map(fn (MediaItem $item): string => $item->rating_key)->all()),
            self::detailsBatchSize(),
        );
    }

    private function enterDetails(SyncRun $run, Library $library): bool
    {
        $needed = $this->needingDetails($library)->count();

        if ($needed === 0) {
            return $this->enterSweep($run, $library);
        }

        $this->advance($run, ['after' => 0], ['phase' => SyncPhase::Details, 'progress_current' => 0, 'progress_total' => $needed]);

        return true;
    }

    private function enterSweep(SyncRun $run, Library $library): bool
    {
        if ($run->kind !== SyncKind::Full) {
            return $this->enterFinish($run, $library);
        }

        $this->advance($run, ['after' => 0], [
            'phase' => SyncPhase::Sweep,
            'progress_current' => 0,
            'progress_total' => $this->unseen($run, $library)->count(),
        ]);

        return true;
    }

    private function enterFinish(SyncRun $run, Library $library): bool
    {
        $this->advance($run, ['after_key' => ''], [
            'phase' => SyncPhase::Finish,
            'progress_current' => 0,
            'progress_total' => MediaItem::query()->where('library_id', $library->id)->count(),
        ]);

        return true;
    }

    /**
     * Record the sync on the library and complete the run. Incremental syncs later ask for changes since the
     * run started; a full sync counts from when it finished (so a manual full sync that ends after the
     * nightly full-sync time stands in for it). The item counts the Sync tab shows are stored here.
     */
    private function finish(SyncRun $run, Library $library): bool
    {
        $library->forceFill([
            'last_synced_at' => $run->started_at ?? Date::now(),
            ...$run->kind === SyncKind::Full ? ['last_full_synced_at' => Date::now()] : [],
            'item_counts' => $this->itemCounts($library),
        ])->save();

        $run->forceFill([
            'status' => SyncStatus::Completed,
            'phase' => null,
            'cursor' => null,
            'finished_at' => Date::now(),
        ])->save();

        return false;
    }

    /**
     * Run a step's database work in one transaction that first locks the run and its library and checks that
     * the step may still write: the run is still active and the library's sync is on. Otherwise nothing is
     * written and no step follows (the run was failed, or sync turned off, while the step waited for the
     * server).
     *
     * The run is locked by an UPDATE of its row, the library by SELECT ... FOR UPDATE: row locks on
     * MariaDB/MySQL and PostgreSQL, and the database's write lock on SQLite, held until the transaction ends.
     * Turning sync off saves the library first, so it waits for a step that holds the locks and then sees the
     * run finished, or the step sees sync off; the purge that follows always runs after the step.
     *
     * @param  Closure(): bool  $work  returns whether another step follows
     */
    private function write(SyncRun $run, Closure $work): bool
    {
        return DB::transaction(function () use ($run, $work): bool {
            SyncRun::query()->whereKey($run->id)->update(['updated_at' => Date::now()]);
            $status = SyncRun::query()->whereKey($run->id)->lockForUpdate()->value('status');
            $syncEnabled = Library::query()->whereKey($run->library_id)->lockForUpdate()->value('sync_enabled');

            if (! $status instanceof SyncStatus || ! $status->isActive()) {
                return false;
            }

            if ($syncEnabled !== true) {
                $run->markFailed('Sync was turned off for this library.');

                return false;
            }

            return $work();
        });
    }

    /**
     * Save the run's next position (with the step number one higher) and other attributes.
     *
     * @param  array<string, mixed>  $cursor
     * @param  array<string, mixed>  $attributes
     */
    private function advance(SyncRun $run, array $cursor, array $attributes = []): void
    {
        $run->forceFill([...$attributes, 'cursor' => [...$cursor, 'step' => $run->cursorInt('step') + 1]])->save();
    }

    /**
     * Indexed items per type, e.g. ['show' => 120, 'season' => 510, 'episode' => 8532].
     *
     * @return array<string, int>
     */
    private function itemCounts(Library $library): array
    {
        $counts = [];

        foreach (MediaItem::query()->toBase()->where('library_id', $library->id)->select('type')->selectRaw('count(*) as aggregate')->groupBy('type')->get() as $row) {
            $counts[(string) $row->type] = (int) $row->aggregate;
        }

        return $counts;
    }

    /**
     * Items flagged for a details read (only types with one are flagged).
     *
     * @return Builder<MediaItem>
     */
    private function needingDetails(Library $library): Builder
    {
        return MediaItem::query()
            ->where('library_id', $library->id)
            ->where('needs_details', true);
    }

    /**
     * @return Builder<MediaItem>
     */
    private function unseen(SyncRun $run, Library $library): Builder
    {
        return MediaItem::query()
            ->where('library_id', $library->id)
            ->where(fn (Builder $query) => $query
                ->whereNull('last_seen_run_id')
                ->orWhere('last_seen_run_id', '!=', $run->id));
    }
}
