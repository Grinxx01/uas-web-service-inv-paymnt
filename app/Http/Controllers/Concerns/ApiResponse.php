<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

trait ApiResponse
{
    /**
     * @param  array<string, mixed>  $extra
     */
    protected function respond(mixed $data = null, string $message = 'OK', int $status = 200, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'message' => $message,
            'data' => $data,
        ], $extra), $status);
    }

    protected function paginated(AnonymousResourceCollection $collection, string $message = 'OK'): JsonResponse
    {
        $payload = $collection->response()->getData(true);

        return response()->json([
            'message' => $message,
            'data' => $payload['data'] ?? [],
            'meta' => $payload['meta'] ?? [],
            'links' => $payload['links'] ?? [],
        ]);
    }

    /**
     * @return array{per_page: int, page: int}
     */
    protected function pageParams(int $default = 10, int $max = 100): array
    {
        return [
            'per_page' => max(1, min($max, (int) request()->integer('per_page', $default))),
            'page' => max(1, (int) request()->integer('page', 1)),
        ];
    }
}
