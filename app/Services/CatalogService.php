<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Models\Book;
use Illuminate\Database\QueryException;

class CatalogService
{
    private ?array $books = null;
    private array $byId = [];

    public function __construct(private AssetUrlResolver $assets) {}

    public function all(): array
    {
        if ($this->books !== null) {
            return $this->books;
        }

        $loaded = $this->loadFromDatabase();
        if ($loaded === null) {
            $loaded = $this->loadFromJson();
        }

        $this->books = $loaded;
        $this->byId = [];
        foreach ($loaded as $book) {
            $this->byId[(int) $book['id']] = $book;
        }

        return $this->books;
    }

    /**
     * Reads active books from MySQL `books` table.
     * Returns null when the table is not yet migrated or empty so rollout is safe.
     */
    private function loadFromDatabase(): ?array
    {
        try {
            $rows = Book::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        } catch (QueryException) {
            return null;
        }

        if ($rows->isEmpty()) {
            return null;
        }

        return $rows->map(function (object $row): array {
            $book = [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'subject' => (string) $row->subject,
                'pages' => (int) $row->pages,
                'reader_pdf_pages' => $row->reader_pdf_pages !== null ? (int) $row->reader_pdf_pages : null,
                'cover' => $row->cover,
                'source' => $row->source,
                'cover_front' => $row->cover_front,
                'cover_back' => $row->cover_back,
                'series' => $row->series,
                'edition' => $row->edition,
                'description' => $row->description,
                'readerBenefits' => $row->reader_benefits,
                'author' => $row->author,
                'publisher' => $row->publisher,
                'language' => $row->language,
                'isbn' => $row->isbn,
                'barcode' => $row->barcode,
            ];

            if ($row->group_id !== null) {
                $book['group_id'] = (string) $row->group_id;
            }
            if ($row->book_group !== null) {
                $book['group'] = (string) $row->book_group;
            }

            return $book;
        })->all();
    }

    private function loadFromJson(): array
    {
        $path = (string) config('headway.catalog_path');
        if (! is_file($path)) {
            throw new HeadwayException(500, 'Catalog source not found (no active DB books and missing '.$path.').');
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            throw new HeadwayException(500, 'Catalog JSON is invalid');
        }

        return $decoded;
    }

    public function publicList(): array
    {
        $assetFields = ['cover', 'cover_front', 'cover_back', 'barcode'];

        return array_map(function (array $book) use ($assetFields) {
            unset($book['source']);

            foreach ($assetFields as $field) {
                $resolved = $this->assets->publicUrl($book[$field] ?? null);
                if ($resolved !== null) {
                    $book[$field] = $resolved;
                }
            }

            return $book;
        }, $this->all());
    }

    public function find(int $id): array
    {
        $this->all();
        if (! isset($this->byId[$id])) {
            throw new HeadwayException(404, 'પુસ્તક મળ્યું નથી.');
        }
        return $this->byId[$id];
    }

    public function validPage(int $bookId, int $page): array
    {
        $book = $this->find($bookId);
        if ($page < 1 || $page > (int) $book['pages']) {
            throw new HeadwayException(400, 'પાનું માન્ય નથી.');
        }
        return $book;
    }
}

