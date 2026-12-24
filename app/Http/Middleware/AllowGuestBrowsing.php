<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets visitors who are not signed in through when the admin has turned guest browsing on.
 */
class AllowGuestBrowsing
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null || $this->settings->guestBrowsing()) {
            return $next($request);
        }

        return redirect()->guest(route('login'));
    }
}
