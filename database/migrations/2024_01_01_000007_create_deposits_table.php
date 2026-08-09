<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('telegram_id');
            $table->decimal('amount', 20, 8);
            $table->string('currency')->default('TRX');
            $table->enum('status', ['pending', 'success', 'failed', 'cancelled'])->default('pending');
            $table->string('reference')->unique();
            $table->string('payment_provider')->nullable();
            $table->boolean('credited')->default(false);
            $table->boolean('referral_commission_processed')->default(false);
            $table->timestamp('referral_commission_processed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('reference');
            $table->index('status');
            $table->index('telegram_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposits');
    }
};
