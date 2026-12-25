<?php

namespace App\Http\Controllers;

use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Home: until browsing arrives, what the viewer's libraries hold and whether a sync is filling them.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('home', [
            'serverLinked' => MediaServer::query()->exists(),
            'libraries' => fn (): array => $this->libraries($request->user()),
        ]);
    }

    /**
     * The libraries with sync on that the viewer may see, by title, with their item counts (none before the
     * first sync finishes) and the sync filling them now.
     *
     * @return list<array{id: int, title: string, counts: list<array{label: string, value: int}>|null, activeRun: array{status: string, phaseLabel: string|null, progressCurrent: int, progressTotal: int|null}|null}>
     */
    private function libraries(?User $viewer): array
    {
        return array_values(Library::query()
            ->with('latestSyncRun')
            ->where('sync_enabled', true)
            ->orderBy('title')
            ->get()
            ->filter(fn (Library $library): bool => $library->minimum_role->allows($viewer))
            ->map(function (Library $library): array {
                $run = $library->latestSyncRun;

                return [
                    'id' => $library->id,
                    'title' => $library->title,
                    'counts' => $library->item_counts === null ? null : array_map(fn (MediaItemType $type): array => [
                        'label' => $type->pluralLabel(),
                        'value' => $library->item_counts[$type->value] ?? 0,
                    ], MediaItemType::forLibrary($library->type)),
                    'activeRun' => $run !== null && $run->status->isActive() ? [
                        'status' => $run->status->value,
                        'phaseLabel' => $run->phaseLabel(),
                        'progressCurrent' => $run->progress_current,
                        'progressTotal' => $run->progress_total,
                    ] : null,
                ];
            })
            ->all());
    }
}
