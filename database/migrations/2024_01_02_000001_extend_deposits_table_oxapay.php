<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->decimal('usd_amount', 20, 2)->nullable()->after('amount');
            $table->string('pay_currency')->nullable()->after('currency');
            $table->string('duration_text')->default('24 hours')->after('pay_currency');
            $table->string('oxapay_track_id')->nullable()->after('reference')->index();
            $table->text('oxapay_address')->nullable()->after('oxapay_track_id');
            $table->text('oxapay_qr_code')->nullable()->after('oxapay_address');
            $table->json('oxapay_raw_response')->nullable()->after('oxapay_qr_code');
            $table->string('blockchain_txid')->nullable()->after('oxapay_raw_response');
            $table->boolean('notification_sent')->default(false)->after('credited');
            $table->timestamp('notification_sent_at')->nullable()->after('notification_sent');
        });

        // Add 'expired' to the status enum (MySQL)
        DB::statement("ALTER TABLE deposits MODIFY COLUMN status ENUM('pending','success','failed','cancelled','expired') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->dropIndex(['oxapay_track_id']);
            $table->dropColumn([
                'usd_amount', 'pay_currency', 'duration_text',
                'oxapay_track_id', 'oxapay_address', 'oxapay_qr_code',
                'oxapay_raw_response', 'blockchain_txid',
                'notification_sent', 'notification_sent_at',
            ]);
        });

        DB::statement("ALTER TABLE deposits MODIFY COLUMN status ENUM('pending','success','failed','cancelled') NOT NULL DEFAULT 'pending'");
    }
};
