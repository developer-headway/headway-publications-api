<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Http\Resources\PublicationGroupResource;
use App\Http\Resources\PublicationResource;
use App\Models\Publication;
use App\Models\PublicationGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PublicationService
{
    private function assetUrl(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }
        return preg_match('#^https?://#i', $path) ? $path : url('/' . ltrim($path, '/'));
    }

    private function formatBook(Publication $pub, int $groupIndex): array
    {
        return (new PublicationResource($pub, $groupIndex))->resolve();
    }

    private function applyPublicationFilters(Builder|HasMany $query, array $filters): void
    {
        if (isset($filters['digital']) && $filters['digital'] !== '' && $filters['digital'] !== null) {
            $query->where('is_digital', filter_var($filters['digital'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['status'])) {
            $query->where('status_key', (string) $filters['status']);
        }

        if (! empty($filters['search'])) {
            $like = '%' . mb_strtolower(trim((string) $filters['search'])) . '%';
            $query->where(function (Builder $q) use ($like) {
                $q->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(subtitle, "")) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(series, "")) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(author, "")) LIKE ?', [$like]);
            });
        }
    }

    private function withStatusCounts(Builder $query, array $filters = []): Builder
    {
        return $query->withCount([
            'publications as total_books_count' => fn(Builder $q) => $this->applyPublicationFilters($q, $filters),
            'publications as publishing_count' => function (Builder $q) use ($filters) {
                $this->applyPublicationFilters($q, $filters);
                $q->where('status_key', 'publishing');
            },
            'publications as listed_count' => function (Builder $q) use ($filters) {
                $this->applyPublicationFilters($q, $filters);
                $q->where('status_key', 'listed');
            },
            'publications as research_count' => function (Builder $q) use ($filters) {
                $this->applyPublicationFilters($q, $filters);
                $q->where('status_key', 'research');
            },
        ]);
    }

    public function groups(): array
    {
        $groups = $this->withStatusCounts(
            PublicationGroup::query()
                ->where('is_active', true)
                ->orderBy('sort_index')
                ->with(['publications' => fn ($q) => $q->select('id', 'group_id', 'front', 'sort_order')])
        )->get();

        return PublicationGroupResource::collection($groups)->resolve();
    }

    public function list(array $filters = []): array
    {
        $hasItemFilter = ! empty($filters['search']) || ! empty($filters['status'])
            || (isset($filters['digital']) && $filters['digital'] !== '' && $filters['digital'] !== null);

        $query = PublicationGroup::query()
            ->where('is_active', true)
            ->orderBy('sort_index')
            ->with(['publications' => fn($q) => $this->applyPublicationFilters($q, $filters)]);

        if (! empty($filters['group'])) {
            $query->where('id', (string) $filters['group']);
        }

        if ($hasItemFilter) {
            $query->whereHas('publications', fn(Builder $q) => $this->applyPublicationFilters($q, $filters));
        }

        $groups = $this->withStatusCounts($query, $filters)->get();

        return [
            'groups' => PublicationGroupResource::collection($groups)->resolve(),
        ];
    }

    public function find(string $id, array $filters = []): array
    {
        // Support group ID lookup with filters & pagination (e.g. /api/publications/group-1?page=1&item_per_page=15&search=...)
        $group = $this->withStatusCounts(
            PublicationGroup::query()
                ->where('id', $id)
                ->where('is_active', true)
                ->with(['publications' => fn ($q) => $this->applyPublicationFilters($q, $filters)]),
            $filters
        )->first();

        if ($group) {
            $allBooks = $group->publications
                ->map(fn (Publication $pub): array => $this->formatBook($pub, (int) $group->sort_index))
                ->all();

            $totalItems = count($allBooks);
            $perPageParam = $filters['item_per_page'] ?? null;
            $perPage = $perPageParam !== null && is_numeric($perPageParam)
                ? max(1, min(200, (int) $perPageParam))
                : max(1, $totalItems);

            $totalPages = max(1, (int) ceil($totalItems / $perPage));
            $currentPage = max(1, min((int) ($filters['page'] ?? 1), $totalPages));
            $offset = ($currentPage - 1) * $perPage;
            $books = array_slice($allBooks, $offset, $perPage);

            return [
                'id' => (string) $group->id,
                'index' => (int) $group->sort_index,
                'name' => (string) $group->name,
                'totalBooks' => (int) $group->total_books_count,
                'statusCounts' => [
                    'publishing' => (int) $group->publishing_count,
                    'listed' => (int) $group->listed_count,
                    'research' => (int) $group->research_count,
                ],
                'isDigitalGroup' => (bool) $group->is_digital_group,
                'pagination' => [
                    'total_items' => $totalItems,
                    'total_page' => $totalPages,
                    'current_page' => $currentPage,
                    'item_per_page' => $perPage,
                    'has_more' => $currentPage < $totalPages,
                ],
                'books' => $books,
            ];
        }

        // Fallback: single publication ID lookup (e.g. /api/publications/extra-04)
        $pub = Publication::query()
            ->with('group')
            ->where('id', $id)
            ->where('is_active', true)
            ->whereHas('group', fn (Builder $q) => $q->where('is_active', true))
            ->first();

        if (! $pub || ! $pub->group) {
            throw new HeadwayException(404, 'પુસ્તક મળ્યું નથી.');
        }

        $formatted = $this->formatBook($pub, (int) $pub->group->sort_index);
        $formatted['groupName'] = (string) $pub->group->name;
        $formatted['isDigitalGroup'] = (bool) $pub->group->is_digital_group;

        return $formatted;
    }
}
