<?php

use App\Models\User;
use App\Services\BackupService;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

Artisan::command('headway:init', function () {
    if (User::admins()->exists()) {
        $this->error('Admin already exists; use headway:reset-admin if required.');
        return 1;
    }

    $name = trim((string) $this->ask('Admin name'));
    $email = strtolower(trim((string) $this->ask('Admin email')));
    $password = (string) $this->secret('Admin password (12+ characters, hidden)');

    if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 12) {
        $this->error('Invalid name, email, or password (min 12 chars).');
        return 1;
    }

    $admin = new User([
        'name' => $name,
        'email' => $email,
        'password_hash' => Hash::make($password),
        'created_at' => ApiResponse::nowMs(),
    ]);
    $admin->role = User::ROLE_ADMIN;
    $admin->master_admin = true;
    $admin->verified = true;
    $admin->disabled = false;
    $admin->save();

    $this->info('Master Admin created. Prices remain disabled until configured in Admin Panel.');
    return 0;
})->purpose('Create the initial Master Admin user');

Artisan::command('headway:backup {path?}', function (BackupService $backups) {
    $dir = config('headway.backup_dir');
    if (! is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    $out = $this->argument('path') ?: $dir . '/backup-' . ApiResponse::nowMs() . '.hbsbak';
    file_put_contents($out, $backups->createEncryptedBackup());
    @chmod($out, 0600);
    $this->info("Encrypted backup saved: {$out}");
    return 0;
})->purpose('Create an AES-256-GCM encrypted HBSBK001 database backup');

Artisan::command('headway:reset-admin', function () {
    $email = strtolower(trim((string) $this->ask('Admin email')));
    $password = (string) $this->secret('New password (12+ chars, hidden)');

    if (mb_strlen($password) < 12) {
        $this->error('12+ characters required.');
        return 1;
    }

    $user = User::admins()->where('email', $email)->first();
    if (! $user) {
        $this->error('Admin not found.');
        return 1;
    }

    User::whereKey($user->id)->update(['password_hash' => Hash::make($password)]);
    DB::table('sessions')->where('user_id', $user->id)->delete();
    $this->info('Admin password reset; all active sessions revoked.');
    return 0;
})->purpose('Reset an admin password and revoke sessions');

Artisan::command('headway:maintenance', function () {
    $now = ApiResponse::nowMs();
    DB::table('sessions')->where('expires_at', '<', $now)->delete();
    DB::table('tokens')->where('expires_at', '<', $now)->orWhereNotNull('used_at')->delete();
    DB::table('rate_limits')->where('expires_at', '<', $now)->delete();
    $this->info('Expired sessions, tokens, and rate limits removed.');
    return 0;
})->purpose('Purge expired sessions, tokens, and rate limit rows');

Artisan::command('headway:import-sqlite {sqlitePath}', function () {
    $path = (string) $this->argument('sqlitePath');
    if (! is_file($path)) {
        $this->error("SQLite file not found: {$path}");
        return 1;
    }

    if (! extension_loaded('pdo_sqlite')) {
        $this->error('Enable php pdo_sqlite extension to run this importer.');
        return 1;
    }

    $this->warn('Starting one-time SQLite -> MySQL import...');
    $sqlite = new PDO('sqlite:' . $path);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $tables = [
        'users',
        'devices',
        'plans',
        'promo_codes',
        'orders',
        'grants',
        'promotion_claims',
        'webhook_events',
        'progress',
        'reading_pages',
        'bookmarks',
        'audit',
    ];

    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    try {
        foreach ($tables as $table) {
            $rows = $sqlite->query("SELECT * FROM {$table}")->fetchAll(PDO::FETCH_ASSOC);
            if (! $rows) {
                continue;
            }
            DB::table($table)->truncate();
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table($table)->insert($chunk);
            }
            $this->info("Imported {$table}: " . count($rows) . ' rows');
        }
    } finally {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    $this->info('SQLite -> MySQL import complete. Active sessions/tokens were intentionally skipped.');
    return 0;
})->purpose('Import existing library.sqlite data into MySQL (preserves IDs & ms timestamps)');

Artisan::command('headway:restore {path}', function (BackupService $backups) {
    $path = (string) $this->argument('path');
    if (! is_file($path)) {
        $this->error("Backup file not found: {$path}");
        return 1;
    }

    $key = (string) config('headway.backup_key', '');
    if (strlen($key) < 48) {
        $this->error('Configure HEADWAY_BACKUP_KEY (48+ characters).');
        return 1;
    }

    $decoded = $backups->decryptBackup((string) file_get_contents($path), $key);
    if (! $this->confirm('This will REPLACE all tables in the current database and revoke all sessions. Continue?')) {
        $this->info('Restore cancelled.');
        return 0;
    }

    $tables = [
        'users',
        'devices',
        'publication_groups',
        'books',
        'publications',
        'plans',
        'promo_codes',
        'orders',
        'grants',
        'promotion_claims',
        'webhook_events',
        'progress',
        'reading_pages',
        'bookmarks',
        'audit',
    ];

    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    try {
        foreach ($tables as $table) {
            if (! isset($decoded['tables'][$table]) || ! is_array($decoded['tables'][$table])) {
                continue;
            }
            DB::table($table)->truncate();
            foreach (array_chunk($decoded['tables'][$table], 200) as $chunk) {
                DB::table($table)->insert($chunk);
            }
            $this->info("Restored {$table}: " . count($decoded['tables'][$table]) . ' rows');
        }
        // Always revoke active sessions, tokens, and rate limits after restore.
        DB::table('sessions')->truncate();
        DB::table('tokens')->truncate();
        DB::table('rate_limits')->truncate();
    } finally {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    DB::table('audit')->insert([
        'user_id' => null,
        'action' => 'backup_restored',
        'detail' => basename($path),
        'created_at' => ApiResponse::nowMs(),
    ]);

    $this->info('Restore complete. All active sessions and tokens have been revoked.');
    return 0;
})->purpose('Offline restore from an encrypted HBSBK001 backup file (revokes all sessions)');

Schedule::command('headway:maintenance')->daily();
Schedule::command('headway:backup')->dailyAt('02:30');
