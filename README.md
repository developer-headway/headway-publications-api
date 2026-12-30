# Headway Publications — Backend (Laravel 11 + MySQL)

Complete Laravel + MySQL API port of `headway-100-books-membership` (v2.0.0) with all 33 endpoints, 15 MySQL tables, single-device binding, dynamic SVG/WebP watermarking, Razorpay payments/webhooks, promo/gift codes, and Master Admin controls.

## Requirements (Backend Developer PC)
- **PHP >= 8.2** with extensions: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `ctype`, `json`, `fileinfo`, `curl`, and **`imagick` (recommended) or `gd` with WebP support** (for book page watermarking).
- **Composer 2.x**
- **MySQL 8.x** (or MariaDB 10.6+)

## Step-by-Step Local Setup

```bash
# 1. Install PHP dependencies
composer install

# 2. Copy environment file
cp .env.example .env

# 3. Generate Laravel app key
php artisan key:generate

# 4. Generate independent 48+ char secrets for HEADWAY_APP_SECRET & HEADWAY_BACKUP_KEY
php -r "echo 'HEADWAY_APP_SECRET=' . bin2hex(random_bytes(48)) . PHP_EOL;"
php -r "echo 'HEADWAY_BACKUP_KEY=' . bin2hex(random_bytes(48)) . PHP_EOL;"
```

Edit `.env`:
- Set your MySQL database credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
- Create the database in MySQL:
  ```sql
  CREATE DATABASE headway_publications CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  ```
- Set `FRONTEND_URL` and `CORS_ALLOWED_ORIGINS`:
  - **Same PC:** `http://localhost:3000`
  - **Cross-PC LAN dev (you & frontend dev on different PCs):**
    ```env
    FRONTEND_URL=http://<FRONTEND_PC_IP>:3000
    CORS_ALLOWED_ORIGINS=http://<FRONTEND_PC_IP>:3000,http://localhost:3000
    HEADWAY_AUTH_MODE=hybrid
    ```

```bash
# 5. Run all 15 table migrations & seeders (plans + dev Master Admin)
php artisan migrate --seed

# 6. Private book pages & catalog are already bundled inside:
#    - storage/app/private/catalog.json
#    - storage/app/private/content/ (100 books, 925 MB)
#    - storage/app/private/sqlite_source/library.sqlite (for future MySQL import)

# 7. Start Laravel server (accessible on LAN)
php artisan serve --host=0.0.0.0 --port=8000
```

## Dev Master Admin Login (Local Only)
Seeded from `.env` (`AdminSeeder` skips automatically when `APP_ENV=production`):
- Email: `admin@headway.local`
- Password: `ChangeMe@123456`

For production, create a fresh Master Admin interactively:
```bash
php artisan headway:init
```

## Useful Artisan Commands
| Command | Purpose |
|---|---|
| `php artisan headway:init` | Create initial Master Admin (production-safe) |
| `php artisan headway:backup` | Create AES-256-GCM encrypted `.hbsbak` backup |
| `php artisan headway:reset-admin` | Reset admin password & revoke all active sessions |
| `php artisan headway:maintenance` | Purge expired sessions, tokens, and rate limits |
| `php artisan headway:import-sqlite /path/to/library.sqlite` | One-time SQLite → MySQL data migration |

## Migrating Existing SQLite Data Later
1. Ensure `pdo_sqlite` is enabled in PHP.
2. Run migrations first: `php artisan migrate`
3. Run: `php artisan headway:import-sqlite /path/to/library.sqlite`
   - Preserves all primary keys and millisecond `BIGINT` timestamps.
   - Active sessions and one-time tokens are intentionally skipped for security.

## Adding New APIs
Follow the existing pattern:
1. Add route in `routes/api.php` inside the right middleware group (`headway.csrf`, `headway.verified`, `headway.device`, `headway.admin`, `headway.master`).
2. Add controller method in `app/Http/Controllers/Api/V1/`.
3. Put business logic in `app/Services/`.
4. Use `ApiResponse::ok(...)` / `throw new HeadwayException(status, message)`.

