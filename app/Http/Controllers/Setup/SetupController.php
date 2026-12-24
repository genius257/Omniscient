<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Sends the visitor to the first unfinished setup step.
 */
class SetupController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        return User::adminExists()
            ? to_route('setup.preferences')
            : to_route('setup.database');
    }
}
