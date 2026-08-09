<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::table('users', function (Blueprint $table): void {
        $table->string('bot_access_status', 20)->default('unknown')->after('status')->index();
        $table->timestamp('bot_access_checked_at')->nullable()->after('bot_access_status');
    }); }
    public function down(): void { Schema::table('users', function (Blueprint $table): void {
        $table->dropIndex(['bot_access_status']);
        $table->dropColumn(['bot_access_status', 'bot_access_checked_at']);
    }); }
};
