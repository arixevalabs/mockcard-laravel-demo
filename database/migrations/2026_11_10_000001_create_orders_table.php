<?php

/**
 * Orders created from payment webhooks, and the webhook events already processed (used only by the
 * fixed handler). orders.payment_intent_id is deliberately NOT unique, like many real schemas, so the
 * database doesn't hide the broken handler's race.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates the tables.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('payment_intent_id')->index();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('status'); // pending | paid | failed | cancelled
            $table->timestamps();
        });

        Schema::create('processed_webhook_events', function (Blueprint $table) {
            $table->string('event_id')->primary();
            $table->timestamp('processed_at')->useCurrent();
        });
    }

    /**
     * Drops the tables.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('processed_webhook_events');
        Schema::dropIfExists('orders');
    }
};
