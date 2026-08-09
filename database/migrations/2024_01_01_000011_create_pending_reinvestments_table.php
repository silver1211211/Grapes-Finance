<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_reinvestments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('telegram_id');
            $table->decimal('amount', 20, 8);
            $table->unsignedBigInteger('plan_id');
            $table->decimal('expected_return', 20, 8);
            $table->integer('duration_hours');
            $table->timestamp('due_at');
            $table->string('token')->unique();
            $table->enum('status', ['pending', 'confirmed', 'expired', 'cancelled'])->default('pending');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index('token');
            $table->index('status');
            $table->index('telegram_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_reinvestments');
    }
};
