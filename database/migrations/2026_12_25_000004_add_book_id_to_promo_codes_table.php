<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->unsignedInteger('book_id')->nullable()->after('plan_scope');
            $table->foreign('book_id', 'promo_codes_book_id_foreign')
                ->references('id')
                ->on('books')
                ->nullOnDelete();
            $table->index('book_id', 'promo_codes_book_id');
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropForeign('promo_codes_book_id_foreign');
            $table->dropIndex('promo_codes_book_id');
            $table->dropColumn('book_id');
        });
    }
};
