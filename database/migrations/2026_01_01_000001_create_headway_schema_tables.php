<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exact 1:1 MySQL port of Headway Publications SQLite schema (15 tables).
     * Timestamps use BIGINT milliseconds to make SQLite -> MySQL import lossless.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 120);
            $table->string('email', 254)->unique();
            $table->string('password_hash', 255); // supports legacy scrypt salt:hex + bcrypt/argon2id
            $table->enum('role', ['member', 'admin'])->default('member');
            $table->boolean('master_admin')->default(false);
            $table->boolean('verified')->default(false);
            $table->boolean('disabled')->default(false);
            $table->bigInteger('created_at');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->char('token_hash', 64)->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('csrf', 64);
            $table->bigInteger('expires_at');
            $table->bigInteger('created_at');
            $table->index('user_id', 'sessions_user');
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->char('token_hash', 64);
            $table->string('label', 80);
            $table->bigInteger('activated_at');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('tokens', function (Blueprint $table) {
            $table->char('token_hash', 64)->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 32); // verify | reset | device
            $table->bigInteger('expires_at');
            $table->bigInteger('used_at')->nullable();
            $table->index(['user_id', 'kind'], 'tokens_user_kind');
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->string('name', 120);
            $table->unsignedBigInteger('amount')->default(0); // paise
            $table->integer('days')->nullable(); // null = lifetime
            $table->boolean('enabled')->default(false);
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('label', 100);
            $table->enum('kind', ['discount', 'gift']);
            $table->enum('plan_scope', ['annual', 'lifetime', 'book_annual', 'book_lifetime', 'any']);
            $table->string('discount_type', 16); // percent | fixed | gift
            $table->unsignedBigInteger('value')->default(0);
            $table->bigInteger('starts_at');
            $table->bigInteger('expires_at');
            $table->unsignedInteger('max_uses');
            $table->unsignedInteger('per_user_limit');
            $table->boolean('enabled')->default(true);
            $table->char('code_hash', 64)->unique();
            $table->string('code_hint', 32);
            $table->foreignId('created_by')->constrained('users');
            $table->bigInteger('created_at');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users');
            $table->string('plan_id', 32);
            $table->unsignedInteger('book_id')->nullable();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('base_amount')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->string('currency', 8)->default('INR');
            $table->string('provider_order_id', 128)->nullable()->unique();
            $table->string('provider_payment_id', 128)->nullable()->unique();
            $table->string('status', 24)->default('created'); // created | paid | failed | refunded | gift
            $table->bigInteger('created_at');

            $table->foreign('plan_id')->references('id')->on('plans');
            $table->foreign('promotion_id')->references('id')->on('promo_codes')->nullOnDelete();
            $table->index('user_id', 'orders_user');
        });

        Schema::create('grants', function (Blueprint $table) {
            $table->uuid('order_id')->primary();
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedInteger('book_id')->nullable();
            $table->bigInteger('starts_at');
            $table->bigInteger('expires_at')->nullable();
            $table->boolean('revoked')->default(false);

            $table->foreign('order_id')->references('id')->on('orders');
            $table->index('user_id', 'grants_user');
        });

        Schema::create('promotion_claims', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('code_id')->constrained('promo_codes');
            $table->foreignId('user_id')->constrained('users');
            $table->uuid('order_id')->unique();
            $table->enum('status', ['reserved', 'redeemed', 'released']);
            $table->bigInteger('created_at');
            $table->bigInteger('redeemed_at')->nullable();

            $table->foreign('order_id')->references('id')->on('orders');
            $table->index(['code_id', 'status'], 'claims_code');
            $table->index(['code_id', 'user_id'], 'claims_user');
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->string('id', 128)->primary();
            $table->string('event', 64);
            $table->bigInteger('created_at');
        });

        Schema::create('progress', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('book_id');
            $table->unsignedInteger('last_page')->default(1);
            $table->bigInteger('updated_at');
            $table->primary(['user_id', 'book_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('reading_pages', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('book_id');
            $table->unsignedInteger('page');
            $table->unsignedInteger('seconds')->default(0);
            $table->bigInteger('updated_at');
            $table->primary(['user_id', 'book_id', 'page']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('bookmarks', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('book_id');
            $table->unsignedInteger('page');
            $table->string('note', 1000)->default('');
            $table->bigInteger('created_at');
            $table->primary(['user_id', 'book_id', 'page']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('audit', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 64);
            $table->string('detail', 1000)->default('');
            $table->bigInteger('created_at');
            $table->index('created_at', 'audit_created');
        });

        Schema::create('rate_limits', function (Blueprint $table) {
            $table->char('key', 64)->primary();
            $table->unsignedInteger('count');
            $table->bigInteger('expires_at');
        });

        // Default plans seeded immediately to match database/schema.sql
        DB::table('plans')->insertOrIgnore([
            ['id' => 'annual', 'name' => 'વાર્ષિક સભ્યપદ', 'amount' => 0, 'days' => 365, 'enabled' => false],
            ['id' => 'lifetime', 'name' => 'આજીવન સભ્યપદ', 'amount' => 0, 'days' => null, 'enabled' => false],
            ['id' => 'book_annual', 'name' => 'એક પુસ્તક · વાર્ષિક', 'amount' => 0, 'days' => 365, 'enabled' => false],
            ['id' => 'book_lifetime', 'name' => 'એક પુસ્તક · આજીવન', 'amount' => 0, 'days' => null, 'enabled' => false],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_limits');
        Schema::dropIfExists('audit');
        Schema::dropIfExists('bookmarks');
        Schema::dropIfExists('reading_pages');
        Schema::dropIfExists('progress');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('promotion_claims');
        Schema::dropIfExists('grants');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('tokens');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};

