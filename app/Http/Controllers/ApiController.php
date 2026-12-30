<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

abstract class ApiController extends BaseController
{
    protected const DEFAULT_PER_PAGE = 15;

    protected const MAX_PER_PAGE = 100;

    /**
     * Format a standardized success JSON response (keeps existing project envelope).
     */
    protected function successResponse(mixed $data = null, string $message = 'Success', int $status = 200): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * Format a standardized error JSON response.
     */
    protected function errorResponse(string $message = 'Error', int $status = 400, array $errors = []): JsonResponse
    {
        $payload = [
            'status' => false,
            'message' => $message,
            'error' => $message,
        ];

        if (! empty($errors)) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    /**
     * Resolve and cap per-page size from query params (`item_per_page`, `per_page`, `limit`).
     */
    protected function resolvePerPage(
        Request $request,
        int $default = self::DEFAULT_PER_PAGE,
        int $max = self::MAX_PER_PAGE
    ): int {
        $raw = $request->query('item_per_page', $request->query('per_page', $request->query('limit')));

        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return max(1, min($default, $max));
        }

        return max(1, min((int) $raw, $max));
    }

    /**
     * Format a LengthAwarePaginator into the project's exact existing listing JSON shape.
     * Uses `$paginator->total()` (full result set count, never current page count).
     */
    protected function paginatedResponse(
        LengthAwarePaginator $paginator,
        string $message = 'Data retrieved successfully.',
        array $counts = [],
        ?array $items = null,
        int $status = 200
    ): JsonResponse {
        $data = [];

        if (! empty($counts)) {
            $data['counts'] = $counts;
        }

        $data['pagination'] = [
            'total_items' => (int) $paginator->total(),
            'total_page' => max(1, (int) $paginator->lastPage()),
            'current_page' => (int) $paginator->currentPage(),
            'item_per_page' => (int) $paginator->perPage(),
            'has_more' => $paginator->hasMorePages(),
        ];

        $data['items'] = $items ?? array_values($paginator->items());

        return $this->successResponse($data, $message, $status);
    }
}
