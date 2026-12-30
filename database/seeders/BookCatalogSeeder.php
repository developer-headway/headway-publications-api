<?php

namespace Database\Seeders;

use App\Support\ApiResponse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BookCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $path = (string) config('headway.catalog_path', storage_path('app/private/catalog.json'));
        if (! is_file($path)) {
            $this->command?->error("Catalog JSON not found: {$path}");
            return;
        }

        $books = json_decode((string) file_get_contents($path), true);
        if (! is_array($books)) {
            $this->command?->error("Invalid JSON in catalog file: {$path}");
            return;
        }

        $now = ApiResponse::nowMs();
        $count = 0;

        DB::transaction(function () use ($books, $now, &$count) {
            foreach ($books as $book) {
                $id = (int) ($book['id'] ?? 0);
                if ($id < 1) {
                    continue;
                }

                $exists = DB::table('books')->where('id', $id)->exists();
                $payload = [
                    'title' => (string) ($book['title'] ?? ''),
                    'subject' => (string) ($book['subject'] ?? ''),
                    'pages' => (int) ($book['pages'] ?? 0),
                    'reader_pdf_pages' => isset($book['reader_pdf_pages']) ? (int) $book['reader_pdf_pages'] : null,
                    'cover' => isset($book['cover']) ? (string) $book['cover'] : null,
                    'cover_front' => isset($book['cover_front']) ? (string) $book['cover_front'] : null,
                    'cover_back' => isset($book['cover_back']) ? (string) $book['cover_back'] : null,
                    'barcode' => isset($book['barcode']) ? (string) $book['barcode'] : null,
                    'source' => isset($book['source']) ? (string) $book['source'] : null,
                    'series' => isset($book['series']) ? (string) $book['series'] : null,
                    'book_group' => isset($book['book_group']) ? (string) $book['book_group'] : null,
                    'edition' => isset($book['edition']) ? (string) $book['edition'] : null,
                    'description' => isset($book['description']) ? (string) $book['description'] : null,
                    'reader_benefits' => isset($book['readerBenefits']) ? (string) $book['readerBenefits'] : null,
                    'author' => isset($book['author']) ? (string) $book['author'] : null,
                    'publisher' => isset($book['publisher']) ? (string) $book['publisher'] : null,
                    'language' => isset($book['language']) ? (string) $book['language'] : null,
                    'isbn' => isset($book['isbn']) ? (string) $book['isbn'] : null,
                    'storage_dir' => str_pad((string) $id, 3, '0', STR_PAD_LEFT),
                    'is_active' => true,
                    'sort_order' => $id,
                    'updated_at' => $now,
                ];

                if (! $exists) {
                    $payload['created_at'] = $now;
                }

                DB::table('books')->updateOrInsert(['id' => $id], $payload);
                $count++;
            }
        });

        $this->command?->info("Seeded {$count} books into MySQL `books` table.");
    }
}
