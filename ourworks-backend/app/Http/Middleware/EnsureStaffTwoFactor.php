<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffTwoFactor
{
    /**
     * Staff tools expose emails and who is behind each pseudonym, so they
     * need an account protected by two-factor authentication.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasTwoFactorEnabled()) {
            abort(403, 'Turn on two-factor authentication on your account page to use the moderation tools.');
        }

        return $next($request);
    }
}
