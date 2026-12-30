<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        // Never seed default admin credentials automatically in production.
        if (config('headway.production')) {
            $this->command?->warn('Skipping AdminSeeder in production. Use: php artisan headway:init');
            return;
        }

        if (User::admins()->exists()) {
            return;
        }

        $name = env('SEED_ADMIN_NAME', 'Headway Master Admin');
        $email = strtolower(trim((string) env('SEED_ADMIN_EMAIL', 'admin@headway.local')));
        $password = (string) env('SEED_ADMIN_PASSWORD', 'ChangeMe@123456');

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

        $this->command?->info("Dev Master Admin created: {$email}");
    }
}

