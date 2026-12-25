<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MediaItemType;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StartSyncRequest;
use App\Http\Requests\Admin\UpdateSyncScheduleRequest;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\SyncRun;
use App\Services\Sync\SyncStarter;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin: the sync schedule, every library's index state with "Sync now", and recent runs.
 */
class SyncController extends Controller
{
    /** Recent runs listed on the page. */
    private const int RECENT_RUNS = 20;

    public function index(Request $request, Settings $settings): Response
    {
        return Inertia::render('admin/sync', [
            'schedule' => [
                'intervalMinutes' => $settings->syncIntervalMinutes(),
                'intervals' => array_map(fn (int $minutes): array => [
                    'value' => $minutes,
                    'label' => self::intervalLabel($minutes),
                ], Settings::SYNC_INTERVALS),
                'fullSyncTime' => $settings->fullSyncTime(),
                'timezone' => $settings->timezone(),
            ],
            'libraries' => fn (): array => $this->libraries(),
            'runs' => fn (): array => $this->runs(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Sync every library with sync on.
     */
    public function store(StartSyncRequest $request, SyncStarter $starter): RedirectResponse
    {
        $libraries = Library::query()->where('sync_enabled', true)->get();

        if ($libraries->isEmpty()) {
            return back()->withErrors(['sync' => __('Turn on sync for a library first.')]);
        }

        $started = 0;

        foreach ($libraries as $library) {
            if ($starter->start($library, $request->kind(), SyncTrigger::Manual) !== null) {
                $started++;
            }
        }

        return back()->with('status', $started > 0 ? 'sync-started' : 'sync-already-running');
    }

    public function storeLibrary(StartSyncRequest $request, Library $library, SyncStarter $starter): RedirectResponse
    {
        if (! $library->sync_enabled) {
            return back()->withErrors(['sync' => __('Sync is off for :library.', ['library' => $library->title])]);
        }

        $run = $starter->start($library, $request->kind(), SyncTrigger::Manual);

        return back()->with('status', $run !== null ? 'sync-started' : 'sync-already-running');
    }

    public function updateSchedule(UpdateSyncScheduleRequest $request, Settings $settings): RedirectResponse
    {
        $settings->setSyncIntervalMinutes($request->integer('interval_minutes'));
        $settings->setFullSyncTime($request->string('full_sync_time')->toString());

        return back()->with('status', 'schedule-saved');
    }

    /**
     * Every library (by server, then title) with its item counts per type (stored when a sync finishes; none
     * before the first), last sync and latest run.
     *
     * @return list<array<string, mixed>>
     */
    private function libraries(): array
    {
        $libraries = Library::query()
            ->with(['mediaServer', 'latestSyncRun'])
            ->orderBy(MediaServer::query()->select('name')->whereColumn('media_servers.id', 'libraries.media_server_id'))
            ->orderBy('title')
            ->get();

        return array_values($libraries->map(function (Library $library): array {
            $run = $library->latestSyncRun;

            return [
                'id' => $library->id,
                'title' => $library->title,
                'type' => $library->type->value,
                'typeLabel' => $library->type->label(),
                'serverName' => $library->mediaServer->name,
                'syncEnabled' => $library->sync_enabled,
                'counts' => $library->item_counts === null ? [] : array_map(fn (MediaItemType $type): array => [
                    'label' => $type->pluralLabel(),
                    'value' => $library->item_counts[$type->value] ?? 0,
                ], MediaItemType::forLibrary($library->type)),
                'lastSyncedAt' => $library->last_synced_at?->toIso8601String(),
                'lastFullSyncedAt' => $library->last_full_synced_at?->toIso8601String(),
                'activeRun' => $run !== null && $run->status->isActive() ? [
                    'id' => $run->id,
                    'kind' => $run->kind->value,
                    'status' => $run->status->value,
                    'phaseLabel' => $run->phaseLabel(),
                    'progressCurrent' => $run->progress_current,
                    'progressTotal' => $run->progress_total,
                    'startedAt' => $run->started_at?->toIso8601String(),
                ] : null,
                'lastError' => $run?->status === SyncStatus::Failed ? $run->error : null,
            ];
        })->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function runs(): array
    {
        return array_values(SyncRun::query()
            ->with('library.mediaServer')
            ->orderByDesc('id')
            ->limit(self::RECENT_RUNS)
            ->get()
            ->map(fn (SyncRun $run): array => [
                'id' => $run->id,
                'libraryTitle' => $run->library->title,
                'serverName' => $run->library->mediaServer->name,
                'kind' => $run->kind->value,
                'trigger' => $run->trigger->value,
                'status' => $run->status->value,
                'itemsAdded' => $run->items_added,
                'itemsUpdated' => $run->items_updated,
                'itemsRemoved' => $run->items_removed,
                'error' => $run->error,
                'startedAt' => $run->started_at?->toIso8601String(),
                'finishedAt' => $run->finished_at?->toIso8601String(),
                'durationSeconds' => $run->durationSeconds(),
            ])
            ->all());
    }

    private static function intervalLabel(int $minutes): string
    {
        return match (true) {
            $minutes === 1440 => __('Once a day'),
            $minutes === 60 => __('Every hour'),
            $minutes % 60 === 0 => __('Every :count hours', ['count' => intdiv($minutes, 60)]),
            default => __('Every :count minutes', ['count' => $minutes]),
        };
    }
}
