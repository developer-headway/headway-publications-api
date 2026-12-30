<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->string('title', 255);
            $table->string('subject', 500)->default('');
            $table->unsignedSmallInteger('pages');
            $table->unsignedSmallInteger('reader_pdf_pages')->nullable();

            $table->string('cover', 255)->nullable();
            $table->string('cover_front', 255)->nullable();
            $table->string('cover_back', 255)->nullable();
            $table->string('barcode', 255)->nullable();
            $table->string('source', 500)->nullable(); // private archive reference, never exposed via API

            $table->string('series', 255)->nullable();
            $table->string('book_group', 120)->nullable(); // optional future grouping column
            $table->string('edition', 120)->nullable();
            $table->text('description')->nullable();
            $table->text('reader_benefits')->nullable(); // mapped to readerBenefits in API JSON
            $table->string('author', 120)->nullable();
            $table->string('publisher', 160)->nullable();
            $table->string('language', 64)->nullable();
            $table->string('isbn', 32)->nullable();

            $table->string('storage_dir', 64);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->bigInteger('created_at');
            $table->bigInteger('updated_at');

            $table->index(['is_active', 'sort_order', 'id'], 'books_active_order');
            $table->index('series', 'books_series');
            $table->index('book_group', 'books_group');
            $table->index('isbn', 'books_isbn');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
