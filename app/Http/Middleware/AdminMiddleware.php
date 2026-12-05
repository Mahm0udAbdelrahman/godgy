<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminMiddleware
{
    /**
     * Only active dashboard users (admins / assistants) that have at least one role.
     * App users (trainees, gym owners, staff) are never allowed in the dashboard.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        if (! $user || $user->type !== null || ! $user->is_active || $user->roles->isEmpty()) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }
}
