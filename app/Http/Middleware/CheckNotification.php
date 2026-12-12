<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckNotification
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $notification_id = $request->query('notification_id');
        if($notification_id)
        {
            $user = $request->user();
            if($user)
            {
              // a link from the admin queue: the item is now read for this admin
              \App\Models\AdminNotification::find((int) $notification_id)?->markReadBy($user);

            }
        }
        return $next($request);
    }
}
