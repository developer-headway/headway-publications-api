<?php

namespace App\Services;

use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;

class AuditService
{
    public function log(?int $userId, string $action, string $detail = ''): void
    {
        DB::table('audit')->insert([
            'user_id' => $userId,
            'action' => $action,
            'detail' => mb_substr($detail, 0, 1000),
            'created_at' => ApiResponse::nowMs(),
        ]);
    }

    public function limit(string $key, int $max = 10, int $windowMs = 900000): void
    {
        $hash = ApiResponse::sha256($key);
        $now = ApiResponse::nowMs();

        DB::transaction(function () use ($hash, $max, $windowMs, $now) {
            $row = DB::table('rate_limits')->where('key', $hash)->lockForUpdate()->first();
            if ($row && $row->expires_at > $now && $row->count >= $max) {
                throw new \App\Exceptions\HeadwayException(
                    429,
                    'ઘણા પ્રયાસ થયા છે. થોડી વાર પછી ફરી પ્રયાસ કરો.'
                );
            }
            if (! $row || $row->expires_at <= $now) {
                DB::table('rate_limits')->updateOrInsert(
                    ['key' => $hash],
                    ['count' => 1, 'expires_at' => $now + $windowMs]
                );
            } else {
                DB::table('rate_limits')->where('key', $hash)->increment('count');
            }
        });
    }
}

