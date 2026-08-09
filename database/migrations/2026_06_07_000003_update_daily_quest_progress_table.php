<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_quest_progress', function (Blueprint $table) {
            if (!Schema::hasColumn('daily_quest_progress', 'reward_amount')) {
                $table->decimal('reward_amount', 20, 8)->default(0.25)->after('claimed_at');
            }
            if (!Schema::hasColumn('daily_quest_progress', 'metadata')) {
                $table->json('metadata')->nullable()->after('reward_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('daily_quest_progress', function (Blueprint $table) {
            $table->dropColumn(['reward_amount', 'metadata']);
        });
    }
};
