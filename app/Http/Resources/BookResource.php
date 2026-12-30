<?php

namespace App\Http\Resources;

use App\Services\AssetUrlResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public catalog book resource.
 * Explicit whitelist — never exposes `source`, `storage_dir`, `created_at`, or `updated_at`.
 */
class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $assets = app(AssetUrlResolver::class);
        $book = is_array($this->resource) ? $this->resource : (array) $this->resource;

        $out = [
            'id' => (int) ($book['id'] ?? 0),
            'title' => (string) ($book['title'] ?? ''),
            'subject' => (string) ($book['subject'] ?? ''),
            'pages' => (int) ($book['pages'] ?? 0),
            'reader_pdf_pages' => isset($book['reader_pdf_pages']) && $book['reader_pdf_pages'] !== null
                ? (int) $book['reader_pdf_pages']
                : null,
            'cover' => $assets->publicUrl($book['cover'] ?? null),
            'cover_front' => $assets->publicUrl($book['cover_front'] ?? null),
            'cover_back' => $assets->publicUrl($book['cover_back'] ?? null),
            'series' => $book['series'] ?? null,
            'edition' => $book['edition'] ?? null,
            'description' => $book['description'] ?? null,
            'readerBenefits' => $book['readerBenefits'] ?? ($book['reader_benefits'] ?? null),
            'author' => $book['author'] ?? null,
            'publisher' => $book['publisher'] ?? null,
            'language' => $book['language'] ?? null,
            'isbn' => $book['isbn'] ?? null,
            'barcode' => $assets->publicUrl($book['barcode'] ?? null),
        ];

        if (isset($book['group_id']) && $book['group_id'] !== null) {
            $out['group_id'] = (string) $book['group_id'];
        }
        if (isset($book['group']) && $book['group'] !== null) {
            $out['group'] = (string) $book['group'];
        }

        return $out;
    }
}
