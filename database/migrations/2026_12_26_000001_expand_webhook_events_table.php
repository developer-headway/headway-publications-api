<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_events', function (Blueprint $table) {
            $table->string('provider_order_id', 128)->nullable()->after('event');
            $table->string('provider_payment_id', 128)->nullable()->after('provider_order_id');
            $table->string('signature', 128)->nullable()->after('provider_payment_id');
            $table->longText('payload')->nullable()->after('signature');
            $table->string('status', 24)->default('received')->after('payload'); // received | processed | ignored | failed
            $table->string('error_message', 1000)->nullable()->after('status');
            $table->bigInteger('processed_at')->nullable()->after('error_message');

            $table->index('provider_order_id', 'webhook_events_order');
            $table->index('provider_payment_id', 'webhook_events_payment');
            $table->index('status', 'webhook_events_status');
        });
    }

    public function down(): void
    {
        Schema::table('webhook_events', function (Blueprint $table) {
            $table->dropIndex('webhook_events_order');
            $table->dropIndex('webhook_events_payment');
            $table->dropIndex('webhook_events_status');
            $table->dropColumn([
                'provider_order_id',
                'provider_payment_id',
                'signature',
                'payload',
                'status',
                'error_message',
                'processed_at',
            ]);
        });
    }
};
