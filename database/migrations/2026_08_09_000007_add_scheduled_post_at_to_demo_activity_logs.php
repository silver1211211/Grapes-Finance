<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demo_activity_logs', function (Blueprint $table) {
            $table->timestamp('scheduled_post_at', precision: 3)->nullable()->after('blockchain_transaction_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('demo_activity_logs', fn (Blueprint $table) => $table->dropColumn('scheduled_post_at'));
    }
};
