<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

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
        if (
            count($parts) === 2
            && strlen($parts[0]) === 64
            && strlen($parts[1]) === 128
            && ctype_xdigit($parts[0])
            && ctype_xdigit($parts[1])
        ) {
            $ok = $this->verifyLegacyNodeScrypt($password, $parts[0], strtolower($parts[1]));
            if ($ok && $rehashUserId !== null) {
                User::whereKey($rehashUserId)->update([
                    'password_hash' => Hash::make($password),
                ]);
            }

            return $ok;
        }

        return false;
    }

    /**
     * Verifies legacy Node.js crypto.scrypt(password, salt, 64, { N:32768, r:8, p:1, maxmem:64MB }).
     * Credentials are passed over stdin JSON — never as CLI args (prevents process-list leaks & injection).
     */
    private function verifyLegacyNodeScrypt(string $password, string $salt, string $expectedHex): bool
    {
        $script = 'const c=require("crypto");'
            .'let d="";process.stdin.on("data",x=>d+=x);'
            .'process.stdin.on("end",()=>{try{'
            .'const {p,s}=JSON.parse(d);'
            .'c.scrypt(p,s,64,{N:32768,r:8,p:1,maxmem:64*1024*1024},(e,k)=>{'
            .'if(e)process.exit(2);process.stdout.write(k.toString("hex"));});'
            .'}catch(err){process.exit(3);}});';

        try {
            $process = new Process(['node', '-e', $script]);
            $process->setTimeout(10);
            $process->setInput(json_encode(['p' => $password, 's' => $salt], JSON_UNESCAPED_UNICODE));
            $process->run();

            if (! $process->isSuccessful()) {
                Log::warning('Legacy scrypt verification failed to execute node', [
                    'exit_code' => $process->getExitCode(),
                    'stderr' => trim($process->getErrorOutput()),
                ]);

                return false;
            }

            $derivedHex = strtolower(trim($process->getOutput()));

            return strlen($derivedHex) === 128 && hash_equals($expectedHex, $derivedHex);
        } catch (\Throwable $e) {
            Log::warning('Legacy scrypt verification error', [
                'exception' => $e->getMessage(),
            ]);

            return false;
        }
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

