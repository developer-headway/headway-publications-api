<?php

namespace App\Services;

use App\Exceptions\HeadwayException;
use Illuminate\Support\Facades\DB;

class BackupService
{
    private const MAGIC = 'HBSBK001';

    /**
     * Generates an AES-256-GCM encrypted gzip JSON dump of all 15 tables
     * using the HBSBK001 envelope format (same header/salt/iv/tag/ciphertext layout).
     */
    public function createEncryptedBackup(): string
    {
        $key = (string) config('headway.backup_key', '');
        if (strlen($key) < 48) {
            throw new HeadwayException(500, 'Configure HEADWAY_BACKUP_KEY (48+ characters)');
        }

        $tables = [
            'users', 'sessions', 'devices', 'tokens', 'publication_groups', 'books', 'publications',
            'plans', 'promo_codes', 'orders', 'grants', 'promotion_claims', 'webhook_events',
            'progress', 'reading_pages', 'bookmarks', 'audit', 'rate_limits',
        ];

        $dump = ['format' => 'headway-mysql-v2', 'exported_at' => gmdate('c'), 'tables' => []];
        foreach ($tables as $t) {
            $dump['tables'][$t] = DB::table($t)->get()->all();
        }

        $gzipped = gzencode(json_encode($dump, JSON_UNESCAPED_UNICODE), 9);
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $derivedKey = hash_pbkdf2('sha256', $key, $salt, 100000, 32, true);
        $tag = '';
        $cipher = openssl_encrypt($gzipped, 'aes-256-gcm', $derivedKey, OPENSSL_RAW_DATA, $iv, $tag);

        return self::MAGIC.$salt.$iv.$tag.$cipher;
    }

    public function decryptBackup(string $blob, string $key): array
    {
        if (substr($blob, 0, 8) !== self::MAGIC) {
            throw new HeadwayException(400, 'Not a Headway backup');
        }

        $salt = substr($blob, 8, 16);
        $iv = substr($blob, 24, 12);
        $tag = substr($blob, 36, 16);
        $cipher = substr($blob, 52);

        $derivedKey = hash_pbkdf2('sha256', $key, $salt, 100000, 32, true);
        $gzipped = openssl_decrypt($cipher, 'aes-256-gcm', $derivedKey, OPENSSL_RAW_DATA, $iv, $tag);

        if ($gzipped === false) {
            throw new HeadwayException(400, 'Backup decryption failed — check BACKUP_KEY');
        }

        $json = gzdecode($gzipped);
        $decoded = json_decode((string) $json, true);

        if (! is_array($decoded) || ! isset($decoded['tables'])) {
            throw new HeadwayException(400, 'Invalid backup payload');
        }

        return $decoded;
    }
}

