<?php

namespace Database\Seeders;

use App\Support\ApiResponse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PublicationSeeder extends Seeder
{
    public function run(): void
    {
        $path = storage_path('app/private/publications.json');
        if (! is_file($path)) {
            $this->command?->error("Publications JSON not found: {$path}");
            return;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || ! isset($decoded['groups']) || ! is_array($decoded['groups'])) {
            $this->command?->error("Invalid JSON structure in: {$path}");
            return;
        }

        $now = ApiResponse::nowMs();
        $groupCount = 0;
        $pubCount = 0;
        $booksLinked = 0;

        DB::transaction(function () use ($decoded, $now, &$groupCount, &$pubCount, &$booksLinked) {
            foreach ($decoded['groups'] as $g) {
                $groupId = (string) ($g['id'] ?? '');
                if ($groupId === '') {
                    continue;
                }

                $groupExists = DB::table('publication_groups')->where('id', $groupId)->exists();
                $groupPayload = [
                    'sort_index' => (int) ($g['index'] ?? $groupCount),
                    'name' => (string) ($g['name'] ?? ''),
                    'is_digital_group' => (bool) ($g['isDigitalGroup'] ?? false),
                    'is_active' => true,
                    'updated_at' => $now,
                ];
                if (! $groupExists) {
                    $groupPayload['created_at'] = $now;
                }

                DB::table('publication_groups')->updateOrInsert(['id' => $groupId], $groupPayload);
                $groupCount++;

                $order = 0;
                foreach (($g['books'] ?? []) as $b) {
                    $pubId = (string) ($b['id'] ?? '');
                    if ($pubId === '') {
                        continue;
                    }
                    $order++;

                    $digitalId = isset($b['digitalId']) && $b['digitalId'] !== null ? (int) $b['digitalId'] : null;
                    if ($digitalId !== null && ! DB::table('books')->where('id', $digitalId)->exists()) {
                        $digitalId = null;
                    }

                    $pubExists = DB::table('publications')->where('id', $pubId)->exists();
                    $pubPayload = [
                        'group_id' => $groupId,
                        'digital_id' => $digitalId,
                        'sequence' => isset($b['sequence']) && $b['sequence'] !== null ? (int) $b['sequence'] : null,
                        'series' => isset($b['series']) ? (string) $b['series'] : null,
                        'is_digital' => (bool) ($b['isDigital'] ?? false),
                        'title' => (string) ($b['title'] ?? ''),
                        'subtitle' => isset($b['subtitle']) && $b['subtitle'] !== '' ? (string) $b['subtitle'] : null,
                        'edition' => isset($b['edition']) ? (string) $b['edition'] : null,
                        'description' => isset($b['description']) ? (string) $b['description'] : null,
                        'reader_benefits' => isset($b['readerBenefits']) && $b['readerBenefits'] !== '' ? (string) $b['readerBenefits'] : null,
                        'author' => isset($b['author']) ? (string) $b['author'] : null,
                        'publisher' => isset($b['publisher']) ? (string) $b['publisher'] : null,
                        'language' => isset($b['language']) ? (string) $b['language'] : null,
                        'pages' => isset($b['pages']) && $b['pages'] !== null ? (int) $b['pages'] : null,
                        'status_key' => (string) ($b['statusKey'] ?? 'publishing'),
                        'status_text' => isset($b['statusText']) ? (string) $b['statusText'] : null,
                        'price' => isset($b['price']) && $b['price'] !== null ? (int) $b['price'] : null,
                        'isbn' => isset($b['isbn']) && $b['isbn'] !== null ? (string) $b['isbn'] : null,
                        'purchase_url' => isset($b['purchaseUrl']) && $b['purchaseUrl'] !== null ? (string) $b['purchaseUrl'] : null,
                        'front' => isset($b['front']) ? (string) $b['front'] : null,
                        'back' => isset($b['back']) ? (string) $b['back'] : null,
                        'is_active' => true,
                        'sort_order' => $order,
                        'updated_at' => $now,
                    ];
                    if (! $pubExists) {
                        $pubPayload['created_at'] = $now;
                    }

                    DB::table('publications')->updateOrInsert(['id' => $pubId], $pubPayload);
                    $pubCount++;

                    // Sync `books.group_id` and `books.book_group` for digital books
                    if ($digitalId !== null) {
                        $updated = DB::table('books')
                            ->where('id', $digitalId)
                            ->update([
                                'group_id' => $groupId,
                                'book_group' => (string) ($g['name'] ?? ''),
                                'updated_at' => $now,
                            ]);
                        if ($updated) {
                            $booksLinked++;
                        }
                    }
                }
            }
        });

        $this->command?->info("Seeded {$groupCount} publication groups, {$pubCount} publications, and linked {$booksLinked} digital books.");
    }
}
