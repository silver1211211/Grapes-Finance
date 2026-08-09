<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_red_packet_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_red_packet_task_id')
                  ->constrained('admin_red_packet_tasks')
                  ->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('telegram_id', 50);
            $table->decimal('amount', 20, 8);
            $table->decimal('balance_before', 20, 8)->default(0);
            $table->decimal('balance_after', 20, 8)->default(0);
            $table->string('reference', 200)->unique();
            $table->enum('status', ['claimed', 'failed'])->default('claimed');
            $table->json('metadata')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();

            // Prevent same user claiming same admin task twice
            $table->unique(['admin_red_packet_task_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_red_packet_claims');
    }
};
