<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_blockchain_match_windows', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->unique();
            $table->timestamp('target_at', precision: 3);
            $table->timestamp('closes_at', precision: 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_blockchain_match_windows');
    }
};
