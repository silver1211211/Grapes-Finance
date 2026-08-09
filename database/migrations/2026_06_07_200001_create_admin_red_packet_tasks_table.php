<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_red_packet_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200)->nullable();
            $table->unsignedInteger('total_claims');
            $table->decimal('total_trx_reward_pool', 20, 8);
            $table->unsignedInteger('claimed_count')->default(0);
            $table->decimal('total_claimed_amount', 20, 8)->default(0);
            $table->enum('status', ['active', 'inactive', 'completed'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_red_packet_tasks');
    }
};
