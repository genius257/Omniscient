<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\PreferencesRequest;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setup step 3: install-wide preferences. Saving them finishes setup.
 */
class PreferencesController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('setup/preferences', PreferencesRequest::formProps($this->settings));
    }

    public function update(PreferencesRequest $request): RedirectResponse
    {
        $request->persist($this->settings);
        $this->settings->markSetupComplete();

        return to_route('home');
    }
}
