<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (DB::getDriverName() === 'mysql') DB::statement("ALTER TABLE withdrawals MODIFY status VARCHAR(32) NOT NULL DEFAULT 'pending'");
        Schema::table('withdrawals', function (Blueprint $table) {
            $table->decimal('net_amount', 20, 8)->nullable()->after('total_deducted');
            $table->unsignedBigInteger('payout_sun')->nullable()->after('net_amount');
            $table->string('blockchain_network', 32)->default('mainnet');
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->timestamp('processing_at')->nullable();
            $table->timestamp('broadcast_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('last_blockchain_check_at')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->string('failure_description', 500)->nullable();
            $table->unsignedInteger('retry_count')->default(0);
            $table->string('processing_source', 32)->nullable();
            $table->string('processing_admin_id', 100)->nullable();
            $table->string('admin_chat_id', 100)->nullable();
            $table->foreignId('withdrawal_batch_id')->nullable()->index();
            $table->unsignedInteger('confirmations')->default(0);
        });
        DB::table('withdrawals')->whereNull('idempotency_key')->orderBy('id')->each(function ($row) {
            DB::table('withdrawals')->where('id', $row->id)->update([
                'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
                'net_amount' => max(0, (float) $row->amount - (float) ($row->fee ?? 0)),
                'payout_sun' => (int) round(max(0, (float) $row->amount - (float) ($row->fee ?? 0)) * 1000000),
            ]);
        });
    }
    public function down(): void { Schema::table('withdrawals', fn (Blueprint $t) => $t->dropColumn(['net_amount','payout_sun','blockchain_network','idempotency_key','processing_at','broadcast_at','confirmed_at','last_blockchain_check_at','failure_code','failure_description','retry_count','processing_source','processing_admin_id','admin_chat_id','withdrawal_batch_id','confirmations'])); }
};
