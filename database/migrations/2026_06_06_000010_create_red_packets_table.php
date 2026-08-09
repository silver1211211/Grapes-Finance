<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('red_packets', function (Blueprint $table) {
            $table->id();
            $table->string('from_name', 200);
            $table->decimal('display_balance', 18, 8)->default(0);
            $table->string('display_currency', 20)->default('TRX');
            $table->unsignedInteger('total_count')->default(25);
            $table->unsignedInteger('remaining_count')->default(25);
            $table->string('claim_url', 500);
            $table->decimal('reward_trx', 18, 8)->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('red_packets');
    }
};
