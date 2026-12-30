<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_groups', function (Blueprint $table) {
            $table->string('id', 32)->primary(); // e.g., group-0 .. group-10
            $table->unsignedInteger('sort_index')->unique();
            $table->string('name', 255);
            $table->boolean('is_digital_group')->default(false);
            $table->boolean('is_active')->default(true);
            $table->bigInteger('created_at');
            $table->bigInteger('updated_at');

            $table->index(['is_active', 'sort_index'], 'pub_groups_active_order');
        });

        Schema::create('publications', function (Blueprint $table) {
            $table->string('id', 64)->primary(); // e.g., g01, ashta-01, extra-04
            $table->string('group_id', 32);
            $table->unsignedInteger('digital_id')->nullable(); // links to books.id when digital
            $table->unsignedInteger('sequence')->nullable();
            $table->string('series', 255)->nullable();
            $table->boolean('is_digital')->default(false);

            $table->string('title', 255);
            $table->string('subtitle', 255)->nullable();
            $table->string('edition', 120)->nullable();
            $table->text('description')->nullable();
            $table->text('reader_benefits')->nullable();
            $table->string('author', 120)->nullable();
            $table->string('publisher', 160)->nullable();
            $table->string('language', 64)->nullable();
            $table->unsignedSmallInteger('pages')->nullable();

            $table->string('status_key', 32)->default('publishing'); // publishing | listed | research
            $table->string('status_text', 255)->nullable();
            $table->unsignedBigInteger('price')->nullable();
            $table->string('isbn', 32)->nullable();
            $table->string('purchase_url', 500)->nullable();
            $table->string('front', 255)->nullable();
            $table->string('back', 255)->nullable();

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->bigInteger('created_at');
            $table->bigInteger('updated_at');

            $table->foreign('group_id')->references('id')->on('publication_groups')->cascadeOnDelete();
            $table->foreign('digital_id')->references('id')->on('books')->nullOnDelete();

            $table->index(['group_id', 'is_active', 'sort_order'], 'pubs_group_order');
            $table->index(['is_digital', 'is_active'], 'pubs_digital');
            $table->index('status_key', 'pubs_status');
            $table->index('digital_id', 'pubs_digital_id');
        });

        // Link existing `books` table directly to `publication_groups`
        Schema::table('books', function (Blueprint $table) {
            $table->string('group_id', 32)->nullable()->after('series');
            $table->foreign('group_id', 'books_group_id_foreign')
                ->references('id')
                ->on('publication_groups')
                ->nullOnDelete();
            $table->index('group_id', 'books_group_id');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropForeign('books_group_id_foreign');
            $table->dropIndex('books_group_id');
            $table->dropColumn('group_id');
        });

        Schema::dropIfExists('publications');
        Schema::dropIfExists('publication_groups');
    }
};
