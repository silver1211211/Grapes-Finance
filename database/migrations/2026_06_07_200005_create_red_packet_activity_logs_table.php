<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('red_packet_activity_logs', function (Blueprint $table) {
            $table->id();
            // admin_task_claim | user_packet_create | user_packet_claim
            $table->string('type', 50);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('telegram_id', 50)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->decimal('amount', 20, 8)->nullable();
            $table->string('reference', 200)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['type', 'user_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('red_packet_activity_logs');
    }
};
