<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('telegram_id');
            $table->unsignedBigInteger('plan_id');
            $table->decimal('amount', 20, 8);
            $table->decimal('expected_return', 20, 8);
            $table->integer('duration_hours');
            $table->timestamp('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->enum('status', ['pending', 'paid', 'cancelled', 'failed'])->default('pending');
            $table->string('unique_reference')->unique();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('status');
            $table->index('due_at');
            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investments');
    }
};
