<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MinimumRole;
use App\Http\Controllers\Controller;
use App\Models\Library;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin: per-library settings (whether it is synced, who can see it).
 */
class LibraryController extends Controller
{
    public function update(Request $request, Library $library): RedirectResponse
    {
        $request->validate([
            'sync_enabled' => ['required_without:minimum_role', 'boolean'],
            'minimum_role' => ['required_without:sync_enabled', Rule::enum(MinimumRole::class)],
        ], [
            'sync_enabled.required_without' => __('Choose a setting to change.'),
            'minimum_role.required_without' => __('Choose a setting to change.'),
        ]);

        if ($request->has('sync_enabled')) {
            $library->sync_enabled = $request->boolean('sync_enabled');
        }

        if ($request->has('minimum_role')) {
            $library->minimum_role = $request->enum('minimum_role', MinimumRole::class) ?? $library->minimum_role;
        }

        $library->save();

        return back()->with('status', 'library-updated');
    }
}
