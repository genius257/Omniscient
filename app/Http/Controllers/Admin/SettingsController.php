<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PreferencesRequest;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin: install-wide settings (same fields as the last setup step).
 */
class SettingsController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('admin/settings', [
            ...PreferencesRequest::formProps($this->settings),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(PreferencesRequest $request): RedirectResponse
    {
        $request->persist($this->settings);

        return back()->with('status', 'settings-saved');
    }
}
