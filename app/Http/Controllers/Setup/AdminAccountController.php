<?php

namespace App\Http\Controllers\Setup;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setup step 2: create the first admin account and sign it in.
 */
class AdminAccountController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function create(): Response|RedirectResponse
    {
        if (User::adminExists()) {
            return to_route('setup.preferences');
        }

        return Inertia::render('setup/admin', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (User::adminExists()) {
            return to_route('setup.preferences');
        }

        $this->lowercaseEmail($request);

        $request->validate([
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ]);

        $admin = new User([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => $request->string('password')->toString(),
        ]);
        $admin->role = Role::Admin;
        $admin->save();

        Auth::login($admin);
        $request->session()->regenerate();

        return to_route('setup.preferences');
    }
}
