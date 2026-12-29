<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('razorpay_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // String so it works with integer, UUID and ULID models.
            $table->string('payable_type')->nullable();
            $table->string('payable_id')->nullable();
            $table->string('key_id');
            $table->string('order_id')->unique();
            $table->string('payment_id')->nullable()->index();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('amount_refunded')->default(0);
            $table->char('currency', 3);
            $table->string('status')->index();
            $table->string('method')->nullable();
            $table->string('description')->nullable();
            $table->json('prefill')->nullable();
            $table->json('tax')->nullable();
            $table->text('success_url')->nullable();
            $table->text('failure_url')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_description')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['payable_type', 'payable_id']);
        });

        Schema::create('razorpay_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('event');
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('razorpay_webhook_events');
        Schema::dropIfExists('razorpay_payments');
    }
};
