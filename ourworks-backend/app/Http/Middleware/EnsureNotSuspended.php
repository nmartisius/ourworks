<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotSuspended
{
    /**
     * Suspended accounts may read and delete their own things, but not create
     * or change anything.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isSuspended() && ! $request->isMethodSafe() && ! $request->isMethod('DELETE')) {
            $until = $user->suspended_until ? ' until '.$user->suspended_until->toDayDateTimeString().' UTC' : '';

            abort(403, "Your account is suspended{$until}: {$user->suspension_reason}");
        }

        return $next($request);
    }
}
