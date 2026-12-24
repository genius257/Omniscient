<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends every request to the first-run setup until it is finished, and hides setup afterwards.
 */
class EnsureSetupIsComplete
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->settings->setupCompleted()) {
            abort_if($request->routeIs('setup.*'), 404);

            return $next($request);
        }

        if ($request->routeIs('setup.*')) {
            return $next($request);
        }

        // Once the admin account exists, it must be able to sign in to finish the last setup step.
        if ($request->routeIs('login', 'login.*', 'logout', 'two-factor.*') && User::adminExists()) {
            return $next($request);
        }

        return to_route('setup.show');
    }
}
