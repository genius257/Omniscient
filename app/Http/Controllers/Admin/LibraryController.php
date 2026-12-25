<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MinimumRole;
use App\Enums\SyncKind;
use App\Enums\SyncTrigger;
use App\Http\Controllers\Controller;
use App\Jobs\PurgeLibraryIndex;
use App\Models\Library;
use App\Services\Sync\SyncStarter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin: per-library settings (whether it is synced, who can see it).
 */
class LibraryController extends Controller
{
    /**
     * Turning sync off stops a running sync and removes the library's index in the background (its settings
     * stay); turning it on starts a full sync, or leaves that to a purge still in progress.
     */
    public function update(Request $request, Library $library, SyncStarter $starter): RedirectResponse
    {
        $request->validate([
            'sync_enabled' => ['required_without:minimum_role', 'boolean'],
            'minimum_role' => ['required_without:sync_enabled', Rule::enum(MinimumRole::class)],
        ], [
            'sync_enabled.required_without' => __('Choose a setting to change.'),
            'minimum_role.required_without' => __('Choose a setting to change.'),
        ]);

        $wasSynced = $library->sync_enabled;

        if ($request->has('sync_enabled')) {
            $library->sync_enabled = $request->boolean('sync_enabled');
        }

        if ($request->has('minimum_role')) {
            $library->minimum_role = $request->enum('minimum_role', MinimumRole::class) ?? $library->minimum_role;
        }

        if ($wasSynced && ! $library->sync_enabled) {
            $library->forceFill(['last_synced_at' => null, 'last_full_synced_at' => null, 'item_counts' => null]);
        }

        $library->save();

        if ($wasSynced && ! $library->sync_enabled) {
            foreach ($library->syncRuns()->active()->get() as $run) {
                $run->markFailed(__('Sync was turned off for this library.'));
            }

            PurgeLibraryIndex::start($library);
        } elseif (! $wasSynced && $library->sync_enabled) {
            $starter->start($library, SyncKind::Full, SyncTrigger::Manual);
        }

        return back()->with('status', 'library-updated');
    }
}
