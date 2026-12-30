<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\ApiController;
use App\Http\Resources\BookResource;
use App\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class CatalogController extends ApiController
{
    public function index(Request $request, CatalogService $catalog)
    {
        $all = $catalog->publicList();
        $totalAll = count($all);

        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $group = trim((string) $request->query('group', ''));
        $series = trim((string) $request->query('series', ''));

        $filtered = array_values(array_filter($all, function (array $book) use ($search, $group, $series): bool {
            if ($group !== '' && (($book['group_id'] ?? '') !== $group && ($book['group'] ?? '') !== $group)) {
                return false;
            }

            if ($series !== '' && ($book['series'] ?? '') !== $series) {
                return false;
            }

            if ($search !== '') {
                $haystack = mb_strtolower(
                    ($book['title'] ?? '').' '
                    .($book['subject'] ?? '').' '
                    .($book['author'] ?? '').' '
                    .($book['isbn'] ?? '')
                );
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalItems = count($filtered);
        $perPageParam = $request->query('item_per_page', $request->query('per_page', $request->query('limit')));
        $perPage = $perPageParam !== null && $perPageParam !== '' && is_numeric($perPageParam)
            ? $this->resolvePerPage($request, 15, self::MAX_PER_PAGE)
            : max(1, min(max($totalItems, 1), self::MAX_PER_PAGE));

        $currentPage = max(1, (int) $request->query('page', 1));
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $safePage = min($currentPage, $totalPages);
        $slice = array_slice($filtered, ($safePage - 1) * $perPage, $perPage);

        $paginator = new LengthAwarePaginator(
            $slice,
            $totalItems,
            $perPage,
            $safePage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return $this->paginatedResponse(
            $paginator,
            'Catalog retrieved successfully.',
            [
                'all' => $totalAll,
                'filtered' => $totalItems,
            ],
            BookResource::collection($slice)->resolve($request)
        );
    }
}
