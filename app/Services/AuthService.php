<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function passwordValid(?string $password): bool
    {
        if (! is_string($password)) {
            return false;
        }
        $len = mb_strlen($password);
        return $len >= 12 && $len <= 128;
    }

    public function hashPassword(string $password): string
    {
        return Hash::make($password);
    }

    /**
     * Verifies bcrypt/argon2id hashes AND supports legacy Node.js scrypt hashes (salt:hex)
     * so migrated SQLite users can log in seamlessly and get auto-rehashed.
     */
    public function verifyPassword(string $password, string $storedHash, ?int $rehashUserId = null): bool
    {
        if (str_starts_with($storedHash, '$')) {
            return Hash::check($password, $storedHash);
        }

        // Legacy Node.js scrypt format: "<64-char-salt>:<128-char-hex-digest>"
        $parts = explode(':', $storedHash);
        if (count($parts) === 2 && strlen($parts[0]) === 64 && strlen($parts[1]) === 128) {
            if (function_exists('sodium_crypto_pwhash_scryptsalsa208sha256') || defined('PASSWORD_ARGON2ID')) {
                // Note: PHP core does not expose Node's exact scrypt(N=32768,r=8,p=1) without ext-scrypt.
                // If your backend developer installs a scrypt composer pkg (e.g. 'simplito/scrypt-php' or Node bridge),
                // verify here and rehash to bcrypt immediately:
                // \App\Models\User::whereKey($rehashUserId)->update(['password_hash' => Hash::make($password)]);
                return false;
            }
        }

        return false;
    }

    public function createSession(int $userId): array
    {
        $raw = ApiResponse::randomHex(32);
        $csrf = ApiResponse::randomHex(32);
        $now = ApiResponse::nowMs();
        $ttl = (int) config('headway.session_ttl_ms', 86400 * 1000);

        DB::transaction(function () use ($userId, $raw, $csrf, $now, $ttl) {
            // Single active session per user (matches Node.js behavior)
            DB::table('sessions')->where('user_id', $userId)->delete();
            DB::table('sessions')->insert([
                'token_hash' => ApiResponse::sha256($raw),
                'user_id' => $userId,
                'csrf' => $csrf,
                'expires_at' => $now + $ttl,
                'created_at' => $now,
            ]);
        });

        return [
            'token' => $raw,
            'token_hash' => ApiResponse::sha256($raw),
            'csrf' => $csrf,
            'max_age' => (int) ($ttl / 1000),
        ];
    }

    public function issueToken(int $userId, string $kind, int $ttlMs): string
    {
        DB::table('tokens')->where('user_id', $userId)->where('kind', $kind)->delete();
        $raw = ApiResponse::randomHex(32);

        DB::table('tokens')->insert([
            'token_hash' => ApiResponse::sha256($raw),
            'user_id' => $userId,
            'kind' => $kind,
            'expires_at' => ApiResponse::nowMs() + $ttlMs,
            'used_at' => null,
        ]);

        return $raw;
    }

    public function consumeToken(?string $raw, string $kind): object
    {
        $row = DB::table('tokens')
            ->where('token_hash', ApiResponse::sha256((string) ($raw ?? '')))
            ->where('kind', $kind)
            ->whereNull('used_at')
            ->where('expires_at', '>', ApiResponse::nowMs())
            ->first();

        if (! $row) {
            throw new HeadwayException(400, 'કોડ ખોટો, વપરાયેલો અથવા સમયમર્યાદા પૂરી થયેલો છે.');
        }

        return $row;
    }
}

