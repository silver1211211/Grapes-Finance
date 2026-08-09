<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawals', function (Blueprint $table) {
            $table->decimal('fee', 20, 8)->default(2)->after('amount');
            $table->decimal('total_deducted', 20, 8)->nullable()->after('fee');
            $table->string('approved_by_telegram_id')->nullable()->after('metadata');
            $table->timestamp('approved_at')->nullable()->after('approved_by_telegram_id');
            $table->string('rejected_by_telegram_id')->nullable()->after('approved_at');
            $table->timestamp('rejected_at')->nullable()->after('rejected_by_telegram_id');
            $table->string('admin_message_id')->nullable()->after('rejected_at');
            $table->string('user_message_id')->nullable()->after('admin_message_id');
            $table->boolean('notification_sent')->default(false)->after('user_message_id');
        });

        // Extend status enum to include 'cancelled'
        DB::statement("ALTER TABLE withdrawals MODIFY COLUMN status ENUM('pending','approved','rejected','paid','cancelled') DEFAULT 'pending'");
    }

    public function down(): void
    {
        Schema::table('withdrawals', function (Blueprint $table) {
            $table->dropColumn([
                'fee',
                'total_deducted',
                'approved_by_telegram_id',
                'approved_at',
                'rejected_by_telegram_id',
                'rejected_at',
                'admin_message_id',
                'user_message_id',
                'notification_sent',
            ]);
        });

        DB::statement("ALTER TABLE withdrawals MODIFY COLUMN status ENUM('pending','approved','rejected','paid') DEFAULT 'pending'");
    }
};
