<?php

namespace App\Http\Middleware;

use App\Support\Mail;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Self-service password reset needs email. Without a mail server an admin resets passwords instead.
 */
class HidePasswordResetWithoutMail
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(
            ! Mail::isConfigured() && $request->routeIs('password.request', 'password.email', 'password.reset', 'password.update'),
            404,
        );

        return $next($request);
    }
}
