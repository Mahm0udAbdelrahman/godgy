<?php

namespace App\Traits;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * Response envelopes of the mobile API contract (/api/v1):
 *   one resource / list : { "data": ..., "message"?: "..." }
 *   paginated list      : { "data": { "data": [...], "current_page", "last_page", "per_page", "total" } }
 *   message only        : { "message": "..." }
 */
trait ApiV1Response
{
    protected function data(mixed $data, ?string $message = null, int $status = 200): JsonResponse
    {
        $body = ['data' => $data];
        if ($message !== null) {
            $body['message'] = $message;
        }

        return response()->json($body, $status);
    }

    protected function message(string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }

    /**
     * @param class-string<\Illuminate\Http\Resources\Json\JsonResource>|callable $resource
     */
    /**
     * @param array<string, int> $stats extra figures for the list (e.g. the price range the filter
     *                                  sheet's slider spans), sent as `stats`
     */
    protected function paginated(LengthAwarePaginator $paginator, string|callable $resource, array $stats = []): JsonResponse
    {
        $items = is_string($resource)
            ? $resource::collection($paginator->getCollection())->resolve()
            : $paginator->getCollection()->map($resource)->values()->all();

        return response()->json(['data' => [
            'data'         => $items,
            'current_page' => $paginator->currentPage(),
            'last_page'    => $paginator->lastPage(),
            'per_page'     => $paginator->perPage(),
            'total'        => $paginator->total(),
        ] + ($stats ? ['stats' => $stats] : [])]);
    }

    /**
     * per_page from the query, capped at 50.
     */
    protected function perPage(int $default = 15): int
    {
        return max(1, min(50, request()->integer('per_page', $default)));
    }
}
