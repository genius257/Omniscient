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
 * Home: one card per library the viewer may see, with what it holds and whether a sync is filling it.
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
     * first sync finishes), when they were last synced and the sync filling them now. Libraries that share a
     * title get their server's name, as in the sidebar.
     *
     * @return list<array{id: int, title: string, type: string, href: string, lastSyncedAt: string|null, counts: list<array{label: string, value: int}>|null, activeRun: array{status: string, phaseLabel: string|null, progressCurrent: int, progressTotal: int|null}|null}>
     */
    private function libraries(?User $viewer): array
    {
        $libraries = Library::query()
            ->with(['latestSyncRun', 'mediaServer'])
            ->visibleTo($viewer)
            ->get()
            ->sortBy([['title', 'asc'], ['mediaServer.name', 'asc'], ['id', 'asc']])
            ->values();

        $titles = Library::displayTitles($libraries);

        return array_values($libraries
            ->map(function (Library $library) use ($titles): array {
                $run = $library->latestSyncRun;

                return [
                    'id' => $library->id,
                    'title' => $titles[$library->id],
                    'type' => $library->type->value,
                    'href' => route('libraries.show', ['library' => $library->id], false),
                    'lastSyncedAt' => $library->last_synced_at?->toIso8601String(),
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
