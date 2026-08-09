<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demo_blockchain_transfers', function (Blueprint $table) {
            $table->timestamp('block_timestamp', precision: 3)->nullable()->after('block_number')->index();
        });

        Schema::table('demo_activity_logs', function (Blueprint $table) {
            $table->timestamp('blockchain_transaction_at', precision: 3)->nullable()->after('blockchain_to_address');
        });
    }

    public function down(): void
    {
        Schema::table('demo_activity_logs', fn (Blueprint $table) => $table->dropColumn('blockchain_transaction_at'));
        Schema::table('demo_blockchain_transfers', fn (Blueprint $table) => $table->dropColumn('block_timestamp'));
    }
};
