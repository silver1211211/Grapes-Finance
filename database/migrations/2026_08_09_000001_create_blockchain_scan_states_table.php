<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blockchain_scan_states', function (Blueprint $table) {
            $table->id();
            $table->string('chain', 32)->unique();
            $table->unsignedBigInteger('last_processed_block')->nullable();
            $table->string('last_processed_block_hash', 128)->nullable();
            $table->unsignedBigInteger('latest_known_block')->nullable();
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamp('last_processed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blockchain_scan_states');
    }
};
