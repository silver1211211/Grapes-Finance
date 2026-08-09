<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_fake_users', function (Blueprint $table) {
            $table->id();
            $table->string('grapes_id');
            $table->string('referral_link');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_fake_users');
    }
};
