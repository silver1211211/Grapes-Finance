<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('red_packets', function (Blueprint $table) {
            // Unique token for personal (user-created) packets — null for community packets
            $table->string('claim_token', 32)->unique()->nullable()->after('claim_url');
            // Telegram ID of the user who sent this personal packet
            $table->string('sender_telegram_id', 50)->nullable()->after('created_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('red_packets', function (Blueprint $table) {
            $table->dropUnique(['claim_token']);
            $table->dropColumn(['claim_token', 'sender_telegram_id']);
        });
    }
};
