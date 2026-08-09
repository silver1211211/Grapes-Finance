<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('red_packets', function (Blueprint $table) {
            // Tracks how much TRX remains in the pool to be distributed
            $table->decimal('remaining_amount_trx', 18, 8)->default(0)->after('reward_trx');
        });

        // Seed existing rows: treat current reward_trx as the per-claim fixed amount,
        // so the remaining pool = remaining_count × reward_trx
        DB::statement('
            UPDATE red_packets
            SET remaining_amount_trx = remaining_count * reward_trx
            WHERE remaining_amount_trx = 0
        ');
    }

    public function down(): void
    {
        Schema::table('red_packets', function (Blueprint $table) {
            $table->dropColumn('remaining_amount_trx');
        });
    }
};
