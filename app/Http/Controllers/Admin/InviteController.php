<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin: single-use registration links. The link is flashed once and never stored in plain text.
 */
class InviteController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'role' => ['required', Rule::enum(Role::class)],
            'valid_for_days' => ['required', 'integer', 'between:1,30'],
        ]);

        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        ['token' => $token] = Invite::issue(
            $admin,
            $request->enum('role', Role::class) ?? Role::User,
            $request->integer('valid_for_days'),
        );

        return back()->with('inviteUrl', route('register', ['invite' => $token]));
    }

    public function destroy(Invite $invite): RedirectResponse
    {
        $invite->delete();

        return back()->with('status', 'invite-revoked');
    }
}
