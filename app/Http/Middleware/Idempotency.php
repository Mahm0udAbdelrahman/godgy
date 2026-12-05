<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Honours the "Idempotency-Key" header (UUID): the first completed response is stored
 * for 24 hours per account + route + key and replayed for retries, so a retried request
 * never books twice or charges commission twice.
 */
class Idempotency
{
    private const TTL = 86400;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! $key || ! $request->user()) {
            return $next($request);
        }

        $cacheKey = 'idem:' . sha1($request->user()->id . '|' . $request->route()->uri() . '|' . json_encode($request->route()->parameters()) . '|' . $key);

        if ($stored = Cache::get($cacheKey)) {
            return response($stored['body'], $stored['status'], ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
        }

        // concurrent duplicates wait for the first one instead of running twice
        return Cache::lock($cacheKey . ':lock', 30)->block(10, function () use ($cacheKey, $request, $next) {
            if ($stored = Cache::get($cacheKey)) {
                return response($stored['body'], $stored['status'], ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
            }

            $response = $next($request);

            if ($response->getStatusCode() < 500) {
                Cache::put($cacheKey, ['status' => $response->getStatusCode(), 'body' => $response->getContent()], self::TTL);
            }

            return $response;
        });
    }
}
