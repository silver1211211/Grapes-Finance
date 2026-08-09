<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demo_fake_users', function (Blueprint $table) {
            $table->string('referral_code', 8)->nullable()->unique()->after('grapes_id');
        });

        DB::table('demo_fake_users')->orderBy('id')->each(function ($user) {
            $query = parse_url((string) $user->referral_link, PHP_URL_QUERY) ?: '';
            parse_str($query, $params);
            $code = strtoupper(trim((string) ($params['start'] ?? '')));

            if (preg_match('/^[A-Z]{2}[A-Z0-9]{6}$/', $code)
                && !DB::table('demo_fake_users')->where('referral_code', $code)->exists()) {
                DB::table('demo_fake_users')->where('id', $user->id)->update(['referral_code' => $code]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('demo_fake_users', fn (Blueprint $table) => $table->dropColumn('referral_code'));
    }
};
