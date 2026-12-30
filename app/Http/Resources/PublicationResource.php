<?php

namespace App\Http\Resources;

use App\Services\AssetUrlResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public publication item resource (explicit whitelist).
 */
class PublicationResource extends JsonResource
{
    public function __construct($resource, private ?int $groupIndex = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $assets = app(AssetUrlResolver::class);
        $pub = $this->resource;
        $index = $this->groupIndex ?? ($pub->relationLoaded('group') && $pub->group ? (int) $pub->group->sort_index : 0);

        return [
            'id' => (string) $pub->id,
            'digitalId' => $pub->digital_id !== null ? (int) $pub->digital_id : null,
            'sequence' => $pub->sequence !== null ? (int) $pub->sequence : null,
            'series' => (string) ($pub->series ?? ''),
            'groupIndex' => $index,
            'groupId' => (string) $pub->group_id,
            'isDigital' => (bool) $pub->is_digital,
            'title' => (string) $pub->title,
            'subtitle' => $pub->subtitle ?? '',
            'edition' => $pub->edition ?? '',
            'description' => $pub->description ?? '',
            'readerBenefits' => $pub->reader_benefits ?? '',
            'author' => $pub->author ?? '',
            'publisher' => $pub->publisher ?? '',
            'language' => $pub->language ?? '',
            'pages' => $pub->pages !== null ? (int) $pub->pages : null,
            'statusKey' => (string) $pub->status_key,
            'statusText' => $pub->status_text ?? '',
            'price' => $pub->price !== null ? (int) $pub->price : null,
            'isbn' => $pub->isbn,
            'purchaseUrl' => $pub->purchase_url,
            'front' => $assets->publicUrl($pub->front),
            'back' => $assets->publicUrl($pub->back),
        ];
    }
}
