<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vault_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique();
            $table->decimal('locked_trx', 20, 8)->default(0);
            $table->decimal('ready_to_claim_trx', 20, 8)->default(0);
            $table->timestamps();
        });
        Schema::create('vault_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vault_account_id')->index();
            $table->foreignId('user_id')->index();
            $table->string('type', 32)->index();
            $table->string('event_key')->unique();
            $table->decimal('amount_trx', 20, 8);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_events');
        Schema::dropIfExists('vault_accounts');
    }
};
