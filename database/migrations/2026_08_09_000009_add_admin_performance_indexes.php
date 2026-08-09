<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->index('created_at', 'users_created_at_index');
            $table->index(['status', 'bot_access_status'], 'users_active_access_index');
        });
        Schema::table('investments', fn (Blueprint $table) => $table->index(['status', 'due_at'], 'investments_due_index'));
        Schema::table('transactions', fn (Blueprint $table) => $table->index('created_at', 'transactions_created_at_index'));
        Schema::table('treasury_snapshots', fn (Blueprint $table) => $table->index('created_at', 'treasury_snapshots_created_at_index'));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_created_at_index');
            $table->dropIndex('users_active_access_index');
        });
        Schema::table('investments', fn (Blueprint $table) => $table->dropIndex('investments_due_index'));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex('transactions_created_at_index'));
        Schema::table('treasury_snapshots', fn (Blueprint $table) => $table->dropIndex('treasury_snapshots_created_at_index'));
    }
};
