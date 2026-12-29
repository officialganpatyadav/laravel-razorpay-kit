<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('razorpay_payments', fn (Blueprint $table) => $table->json('tax')->nullable());
    }

    public function down(): void
    {
        Schema::dropColumns('razorpay_payments', 'tax');
    }
};
