<?php

namespace App\Http\Middleware;

use App\Models\Library;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'isAdmin' => $request->user() instanceof User && $request->user()->isAdmin(),
            ],
            'app' => [
                'version' => config()->string('omniscient.version'),
                'repositoryUrl' => config()->string('omniscient.repository_url'),
                'bugReportUrl' => config()->string('omniscient.repository_url').'/issues/new?'.http_build_query([
                    'template' => 'bug_report.yml',
                    'version' => config()->string('omniscient.version'),
                ]),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'navLibraries' => fn (): array => $this->navLibraries($request),
        ];
    }

    /**
     * The sidebar's library entries: the libraries the viewer may browse, by title, each linking to its
     * default tab. Libraries that share a title get their server's name. Nothing for visitors who may not
     * browse (guest browsing off) or before setup is finished.
     *
     * @return list<array{id: int, title: string, type: string, href: string}>
     */
    private function navLibraries(Request $request): array
    {
        $viewer = $request->user();
        $settings = app(Settings::class);

        if (! $settings->setupCompleted() || ($viewer === null && ! $settings->guestBrowsing())) {
            return [];
        }

        $libraries = Library::query()
            ->visibleTo($viewer instanceof User ? $viewer : null)
            ->with('mediaServer')
            ->get()
            ->sortBy([['title', 'asc'], ['mediaServer.name', 'asc'], ['id', 'asc']])
            ->values();

        $titles = Library::displayTitles($libraries);

        return array_values($libraries->map(fn (Library $library): array => [
            'id' => $library->id,
            'title' => $titles[$library->id],
            'type' => $library->type->value,
            'href' => route('libraries.show', ['library' => $library->id], false),
        ])->all());
    }
}
