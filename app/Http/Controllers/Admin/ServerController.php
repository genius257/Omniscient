<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\MediaServerException;
use App\Contracts\ServerStatus;
use App\Enums\MinimumRole;
use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Models\MediaServer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin: linked servers and their libraries. Server addresses are shown to admins only; tokens never leave
 * the server.
 */
class ServerController extends Controller
{
    public function index(Request $request): Response
    {
        $servers = MediaServer::query()
            ->with(['libraries' => fn ($query) => $query->orderBy('title')])
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/servers', [
            'servers' => $servers->map(fn (MediaServer $server): array => [
                'id' => $server->id,
                'name' => $server->name,
                'version' => $server->version,
                'platform' => $server->platform,
                'address' => $server->base_url,
                'owned' => $server->owned,
                'lastSeenAt' => $server->last_seen_at?->toIso8601String(),
                // ISO 8601 strings in UTC sort like the moments they name.
                'lastSyncedAt' => $server->libraries
                    ->map(fn (Library $library): ?string => $library->last_synced_at?->toIso8601String())
                    ->filter()
                    ->max(),
                'libraries' => $server->libraries->map(fn (Library $library): array => [
                    'id' => $library->id,
                    'title' => $library->title,
                    'type' => $library->type->value,
                    'typeLabel' => $library->type->label(),
                    'syncEnabled' => $library->sync_enabled,
                    'minimumRole' => $library->minimum_role->value,
                    'lastSyncedAt' => $library->last_synced_at?->toIso8601String(),
                ])->all(),
            ])->all(),
            'statuses' => Inertia::defer(fn (): array => $this->statuses($servers)),
            'minimumRoles' => MinimumRole::options(),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Read the server's current libraries. New ones start with sync off, so a library added on the server
     * later never becomes visible until an admin opts in; libraries gone from the server are removed.
     */
    public function refreshLibraries(MediaServer $server): RedirectResponse
    {
        try {
            $libraries = $server->type->client()->libraries($server);
        } catch (MediaServerException $exception) {
            return back()->withErrors(['server' => __('Could not reach :name: :reason.', [
                'name' => $server->name,
                'reason' => rtrim($exception->getMessage(), '.'),
            ])]);
        }

        DB::transaction(function () use ($server, $libraries): void {
            $server->syncLibraries($libraries);
            $server->forceFill(['last_seen_at' => Date::now()])->save();
        });

        return back()->with('status', 'libraries-refreshed');
    }

    /**
     * Forget the server and its library settings (nothing changes on the server itself).
     */
    public function destroy(MediaServer $server): RedirectResponse
    {
        $server->delete();

        return to_route('admin.servers.index')->with('status', 'server-removed');
    }

    /**
     * Check every server concurrently; record when each was last seen online and its current version.
     *
     * @param  Collection<int, MediaServer>  $servers
     * @return array<int, array{online: bool, latencyMs: int|null, error: string|null}>
     */
    private function statuses(Collection $servers): array
    {
        /** @var array<int, ServerStatus> $statuses */
        $statuses = [];

        foreach ($servers->groupBy(fn (MediaServer $server): string => $server->type->value) as $group) {
            $statuses += $group->firstOrFail()->type->client()->statuses($group);
        }

        foreach ($servers as $server) {
            $status = $statuses[$server->id] ?? null;

            if ($status?->online === true) {
                $server->forceFill([
                    'last_seen_at' => Date::now(),
                    'version' => $status->identity->version ?? $server->version,
                ])->save();
            }
        }

        return array_map(fn (ServerStatus $status): array => $status->toArray(), $statuses);
    }
}
