<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\PublicationService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class PublicationController
{
    public function __construct(private PublicationService $publications) {}

    public function index(Request $request)
    {
        $filtered = $this->publications->list([
            'group' => $request->query('group'),
            'digital' => $request->query('digital'),
            'status' => $request->query('status'),
            'search' => $request->query('search'),
        ])['groups'];

        $totalItems = count($filtered);

        $perPageParam = $request->query('item_per_page', $request->query('per_page', $request->query('limit')));
        $perPage = $perPageParam !== null && is_numeric($perPageParam)
            ? max(1, min(100, (int) $perPageParam))
            : max(1, $totalItems);

        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $currentPage = max(1, min((int) $request->query('page', 1), $totalPages));
        $offset = ($currentPage - 1) * $perPage;
        $items = array_slice($filtered, $offset, $perPage);

        return ApiResponse::ok([
            'status' => true,
            'message' => 'Publications retrieved successfully.',
            'data' => [
                'pagination' => [
                    'total_items' => $totalItems,
                    'total_page' => $totalPages,
                    'current_page' => $currentPage,
                    'item_per_page' => $perPage,
                    'has_more' => $currentPage < $totalPages,
                ],
                'items' => $items,
            ],
        ]);
    }

    public function groups(Request $request)
    {
        $all = $this->publications->groups();
        $totalAll = count($all);
        $digitalCount = count(array_filter($all, fn(array $g): bool => ! empty($g['isDigitalGroup'])));
        $nonDigitalCount = $totalAll - $digitalCount;

        $digitalParam = $request->query('digital');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $filtered = array_values(array_filter($all, function (array $g) use ($digitalParam, $search): bool {
            if ($digitalParam !== null && $digitalParam !== '') {
                $wantDigital = filter_var($digitalParam, FILTER_VALIDATE_BOOLEAN);
                if ((bool) $g['isDigitalGroup'] !== $wantDigital) {
                    return false;
                }
            }

            if ($search !== '') {
                $haystack = mb_strtolower(($g['id'] ?? '') . ' ' . ($g['name'] ?? ''));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalItems = count($filtered);

        $perPageParam = $request->query('item_per_page', $request->query('per_page', $request->query('limit')));
        $perPage = $perPageParam !== null && is_numeric($perPageParam)
            ? max(1, min(100, (int) $perPageParam))
            : max(1, $totalItems);

        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $currentPage = max(1, min((int) $request->query('page', 1), $totalPages));
        $offset = ($currentPage - 1) * $perPage;
        $items = array_slice($filtered, $offset, $perPage);

        return ApiResponse::ok([
            'status' => true,
            'message' => 'Publication groups retrieved successfully.',
            'data' => [
                'counts' => [
                    'all' => $totalAll,
                    'digital' => $digitalCount,
                    'non_digital' => $nonDigitalCount,
                    'filtered' => $totalItems,
                ],
                'pagination' => [
                    'total_items' => $totalItems,
                    'total_page' => $totalPages,
                    'current_page' => $currentPage,
                    'item_per_page' => $perPage,
                    'has_more' => $currentPage < $totalPages,
                ],
                'items' => $items,
            ],
        ]);
    }

    public function show(Request $request, string $id)
    {
        return ApiResponse::ok($this->publications->find($id, [
            'digital' => $request->query('digital'),
            'status' => $request->query('status'),
            'search' => $request->query('search'),
            'page' => $request->query('page', 1),
            'item_per_page' => $request->query('item_per_page', $request->query('per_page', $request->query('limit'))),
        ]));
    }
}
