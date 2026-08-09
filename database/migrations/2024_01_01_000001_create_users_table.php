<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('telegram_id')->unique();
            $table->string('username')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->decimal('balance', 20, 8)->default(0);
            $table->decimal('promotional_points', 20, 8)->default(0);
            $table->string('referral_code')->unique()->nullable();
            $table->string('referred_by')->nullable();
            $table->unsignedBigInteger('referral_parent_id')->nullable();
            $table->boolean('channel_joined')->default(false);
            $table->boolean('welcome_bonus_claimed')->default(false);
            $table->enum('status', ['active', 'banned'])->default('active');
            $table->timestamps();

            $table->index('telegram_id');
            $table->index('referral_code');
            $table->index('referral_parent_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
