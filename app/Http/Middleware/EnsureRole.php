<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks users whose role doesn't match the route, e.g. a student opening /lecturer/dashboard gets a 403 page. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if ($request->user()?->role !== $role) {
            abort(403, 'You do not have access to this page.');
        }

        return $next($request);
    }
}
