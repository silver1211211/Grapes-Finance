<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_commissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('deposit_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('referred_user_id');
            $table->unsignedBigInteger('referrer_id');
            $table->integer('level');
            $table->decimal('deposit_amount', 20, 8);
            $table->decimal('commission_percent', 8, 2);
            $table->decimal('commission_amount', 20, 8);
            $table->enum('status', ['paid', 'pending', 'cancelled'])->default('paid');
            $table->string('reference')->unique();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('referrer_id');
            $table->index('referred_user_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_commissions');
    }
};
