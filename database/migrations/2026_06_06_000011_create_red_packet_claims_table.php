<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('red_packet_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('red_packet_id')->constrained('red_packets')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('telegram_id', 50);
            $table->enum('status', ['pending', 'credited', 'failed'])->default('pending');
            $table->decimal('reward_trx', 18, 8)->default(0);
            $table->timestamp('credited_at')->nullable();
            $table->timestamps();
            $table->unique(['red_packet_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('red_packet_claims');
    }
};
