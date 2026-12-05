<?php

namespace App\Traits;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

trait HttpResponse
{
    public function sendResponse(
        int $httpStatus = 200,
        ?string $message = null,
        mixed $data = null,
        ?array $pagination = null,
        int|string|null $code = null,
    ): JsonResponse {
        $response = [
            'status' => $httpStatus >= 200 && $httpStatus < 300,
            'code' => $code ?? $httpStatus,
            'message' => $message,
            'data' => $data,
        ];

        if ($pagination !== null) {
            $response['pagination'] = $pagination;
        }

        return response()->json($response, $httpStatus);
    }

    /**
     * Send a paginated list wrapped with the given API resource.
     */
    public function paginatedResponse(LengthAwarePaginator $paginator, string $resource, ?string $message = null): JsonResponse
    {
        return $this->sendResponse(200, $message, $resource::collection($paginator->getCollection()), [
            'current_page' => $paginator->currentPage(),
            'last_page'    => $paginator->lastPage(),
            'per_page'     => $paginator->perPage(),
            'total'        => $paginator->total(),
        ]);
    }
}
