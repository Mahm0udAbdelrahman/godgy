<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts an API route to app roles, e.g. "user_type:trainee" or "user_type:owner,staff".
 */
class EnsureUserType
{
    public function handle(Request $request, Closure $next, string ...$types): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active || ! in_array($user->type?->value, $types, true)) {
            $message = match (true) {
                $types === ['owner']                                 => __('Only the gym owner can do this.'),
                ! in_array('trainee', $types, true)                  => __('This is for gym owners and their staff.'),
                $types === ['trainee']                               => __('This is for trainees.'),
                default                                              => __('You are not allowed to do this action.'),
            };

            return response()->json(['message' => $message], 403);
        }

        return $next($request);
    }
}
