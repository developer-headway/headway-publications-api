<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['id' => 'annual', 'name' => 'વાર્ષિક સભ્યપદ', 'amount' => 0, 'days' => 365, 'enabled' => false],
            ['id' => 'lifetime', 'name' => 'આજીવન સભ્યપદ', 'amount' => 0, 'days' => null, 'enabled' => false],
            ['id' => 'book_annual', 'name' => 'એક પુસ્તક · વાર્ષિક', 'amount' => 0, 'days' => 365, 'enabled' => false],
            ['id' => 'book_lifetime', 'name' => 'એક પુસ્તક · આજીવન', 'amount' => 0, 'days' => null, 'enabled' => false],
        ];

        foreach ($plans as $plan) {
            DB::table('plans')->updateOrInsert(['id' => $plan['id']], $plan);
        }
    }
}

