<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('piggy_banks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique();
            $table->decimal('accumulated_trx', 20, 8)->default(0);
            $table->timestamp('cycle_started_at')->index();
            $table->timestamps();
        });

        Schema::create('piggy_bank_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index();
            $table->foreignId('piggy_bank_id')->index();
            $table->string('telegram_id');
            $table->timestamp('cycle_started_at')->index();
            $table->decimal('bonus_trx', 20, 8);
            $table->decimal('price_usd', 12, 2);
            $table->string('pay_currency', 20);
            $table->string('network', 80)->nullable();
            $table->string('reference')->unique();
            $table->string('oxapay_track_id')->nullable()->unique();
            $table->text('payment_address')->nullable();
            $table->string('memo')->nullable();
            $table->decimal('pay_amount', 36, 18)->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('blockchain_txid')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('piggy_bank_payments');
        Schema::dropIfExists('piggy_banks');
    }
};
