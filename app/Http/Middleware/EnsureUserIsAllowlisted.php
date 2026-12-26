<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAllowlisted
{
    /**
     * End the access of a user who was taken off the signup allowlist.
     *
     * Runs after authentication, for browser sessions and API tokens alike. A
     * JSON request is only refused, so that the next page visit logs the user
     * out and can still show them why.
     *
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->isAllowlisted()) {
            return $next($request);
        }

        if ($request->hasSession() && ! $request->expectsJson()) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash(
                'error',
                sprintf('Your Spotify account isn\'t authorized to use %s.', config('app.name')),
            );
        }

        throw new AuthenticationException(redirectTo: route('login'));
    }
}
