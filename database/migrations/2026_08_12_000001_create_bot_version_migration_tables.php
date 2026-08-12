<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bot_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version_number')->unique();
            $table->string('bot_username')->unique();
            $table->text('bot_token');
            $table->string('webhook_key', 64)->unique();
            $table->boolean('is_current')->default(false)->index();
            $table->timestamp('activated_at');
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bot_version_user_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('originating_bot_version_id')->constrained('bot_versions')->cascadeOnDelete();
            $table->foreignId('target_bot_version_id')->constrained('bot_versions')->cascadeOnDelete();
            $table->decimal('legacy_available_balance', 20, 8)->default(0);
            $table->timestamp('notice_shown_at')->nullable();
            $table->foreignId('restoration_deposit_id')->nullable()->constrained('deposits')->nullOnDelete();
            $table->timestamp('restored_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'target_bot_version_id'], 'bot_version_user_unique');
            $table->unique('restoration_deposit_id', 'bot_version_restore_deposit_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_version_user_balances');
        Schema::dropIfExists('bot_versions');
    }
};
