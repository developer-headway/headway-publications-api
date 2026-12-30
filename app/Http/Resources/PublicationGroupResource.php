<?php

namespace App\Http\Resources;

use App\Services\AssetUrlResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public publication group resource (uses eager-loaded `publications` and `withCount()` attributes).
 */
class PublicationGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $assets = app(AssetUrlResolver::class);
        $group = $this->resource;

        $previewImages = $this->whenLoaded('publications', function () use ($group, $assets): array {
            return $group->publications
                ->pluck('front')
                ->map(fn (?string $path): ?string => $assets->publicUrl($path))
                ->filter()
                ->take(3)
                ->values()
                ->all();
        }, []);

        return [
            'id' => (string) $group->id,
            'index' => (int) $group->sort_index,
            'name' => (string) $group->name,
            'totalBooks' => (int) ($group->total_books_count ?? 0),
            'statusCounts' => [
                'publishing' => (int) ($group->publishing_count ?? 0),
                'listed' => (int) ($group->listed_count ?? 0),
                'research' => (int) ($group->research_count ?? 0),
            ],
            'isDigitalGroup' => (bool) $group->is_digital_group,
            'preview_images' => is_array($previewImages) ? $previewImages : [],
        ];
    }
}
