<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->decimal('min_amount', 20, 8);
            $table->decimal('max_amount', 20, 8)->nullable();
            $table->integer('duration_hours');
            $table->decimal('return_percent', 8, 2);
            $table->decimal('daily_display_percent', 8, 2);
            $table->string('payment_schedule_text');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
