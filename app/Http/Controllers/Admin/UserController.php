<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Invite;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin: accounts and pending invites on one page.
 */
class UserController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function index(Request $request, Settings $settings): Response
    {
        return Inertia::render('admin/users', [
            'users' => User::query()->orderBy('name')->get()->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'createdAt' => $user->created_at?->toIso8601String(),
                'isCurrentUser' => $user->is($request->user()),
            ]),
            'invites' => Invite::query()->pending()->latest()->get()->map(fn (Invite $invite): array => [
                'id' => $invite->id,
                'role' => $invite->role->value,
                'expiresAt' => $invite->expires_at->toIso8601String(),
                'createdAt' => $invite->created_at?->toIso8601String(),
            ]),
            'roles' => array_map(fn (Role $role): string => $role->value, Role::cases()),
            'registrationMode' => $settings->registrationMode()->value,
            'inviteUrl' => $request->session()->get('inviteUrl'),
            'status' => $request->session()->get('status'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Create an account directly (the way to add people when registration is closed).
     */
    public function store(Request $request): RedirectResponse
    {
        $this->lowercaseEmail($request);

        $request->validate([
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        $user = new User([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => $request->string('password')->toString(),
        ]);
        $user->role = $request->enum('role', Role::class) ?? Role::User;
        $user->save();

        return back()->with('status', 'user-created');
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $request->validate(['role' => ['required', Rule::enum(Role::class)]]);

        $this->ensureNotCurrentUser($request, $user, 'role', __('You cannot change your own role.'));

        $user->role = $request->enum('role', Role::class) ?? Role::User;
        $user->save();

        return back()->with('status', 'role-updated');
    }

    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $request->validate(['password' => $this->passwordRules()]);

        $user->forceFill(['password' => $request->string('password')->toString()])->save();

        return back()->with('status', 'password-reset');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureNotCurrentUser($request, $user, 'user', __('You cannot remove your own account here.'));

        $user->delete();

        return back()->with('status', 'user-removed');
    }

    /**
     * Admins cannot demote or remove themselves, so at least one admin always remains.
     */
    private function ensureNotCurrentUser(Request $request, User $user, string $field, string $message): void
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
