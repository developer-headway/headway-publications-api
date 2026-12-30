<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Storage;

/**
 * Central resolver for:
 * 1. Public preview assets (covers, barcodes under `public/assets/`)
 * 2. Paid/private files (watermarked book pages under `storage/app/private/content/`)
 *    — always gated by an ownership/grant check before minting a temporary signed URL.
 */
class AssetUrlResolver
{
    public function __construct(private MembershipService $membership) {}

    /**
     * Converts a relative public asset path (e.g. `/assets/book-001.jpg`) into a full URL.
     * Leaves absolute `http(s)://` URLs unchanged.
     */
    public function publicUrl(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return preg_match('#^https?://#i', $path) ? $path : url('/' . ltrim($path, '/'));
    }

    /**
     * Resolves the filesystem path for a private book page JPEG on the private disk.
     * Throws 503 if missing. Never exposes the private path in HTTP responses.
     */
    public function privatePagePath(int $bookId, int $page): string
    {
        $relative = str_pad((string) $bookId, 3, '0', STR_PAD_LEFT)
            . '/' . str_pad((string) $page, 4, '0', STR_PAD_LEFT) . '.jpg';

        $fullPath = rtrim((string) config('headway.content_dir'), '/') . '/' . $relative;

        if (! is_file($fullPath)) {
            throw new HeadwayException(503, 'આ પાનું તૈયાર થઈ રહ્યું છે.');
        }

        return $fullPath;
    }

    /**
     * Verifies ownership (active membership / single-book grant / admin role) and returns
     * a temporary, session- & device-bound HMAC-signed URL for `/api/page`.
     */
    public function temporarySignedPageUrl(
        object $user,
        int $bookId,
        int $page,
        string $sessionTokenHash,
        string $deviceTokenHash,
        ?int $ttlMs = null
    ): string {
        $now = ApiResponse::nowMs();

        if (($user->role ?? 'member') !== 'admin') {
            $access = $this->membership->status((int) $user->id, $now, $bookId);
            if (! $access['active']) {
                throw new HeadwayException(403, 'આ પુસ્તક વાંચવા માટે સક્રિય સભ્યપદ જરૂરી છે.');
            }
        }

        $ttl = $ttlMs ?? (int) config('headway.page_token_ttl_ms', 60000);
        $payload = rtrim(strtr(base64_encode(json_encode([
            'u' => (int) $user->id,
            'b' => $bookId,
            'p' => $page,
            's' => $sessionTokenHash,
            'd' => $deviceTokenHash,
            'e' => $now + $ttl,
        ])), '+/', '-_'), '=');

        $sig = hash_hmac('sha256', $payload, (string) config('headway.secret'));

        return url('/api/page') . '?token=' . $payload . '.' . $sig;
    }

    /**
     * Generates a temporary signed URL for a file stored on Laravel's `local` (private) disk
     * after confirming the caller owns access.
     */
    public function temporaryDiskUrl(string $disk, string $relativePath, bool $isAuthorized, int $minutes = 5): string
    {
        if (! $isAuthorized) {
            throw new HeadwayException(403, 'આ ફાઈલ જોવા માટે પરવાનગી નથી.');
        }
        /**
         * @var Storage $disk
         */
        $disk = Storage::disk($disk);
        return $disk->temporaryUrl($relativePath, now()->addMinutes($minutes));
    }
}
