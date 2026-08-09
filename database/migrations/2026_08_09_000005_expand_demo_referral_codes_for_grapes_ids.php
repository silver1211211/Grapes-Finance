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
            $table->string('referral_code', 64)->nullable()->change();
        });

        DB::table('demo_fake_users')->update(['referral_code' => null]);
        DB::table('demo_fake_users')->orderBy('id')->each(function ($user) {
            $query = parse_url((string) $user->referral_link, PHP_URL_QUERY) ?: '';
            parse_str($query, $params);
            $code = strtoupper(trim((string) ($params['start'] ?? '')));
            $expectedSuffix = preg_quote((string) $user->grapes_id, '/');

            if (preg_match('/^[A-Z]{2}'.$expectedSuffix.'$/', $code)
                && !DB::table('demo_fake_users')->where('referral_code', $code)->exists()) {
                DB::table('demo_fake_users')->where('id', $user->id)->update(['referral_code' => $code]);
            }
        });
    }

    public function down(): void
    {
        DB::table('demo_fake_users')->update(['referral_code' => null]);
        Schema::table('demo_fake_users', fn (Blueprint $table) => $table->string('referral_code', 8)->nullable()->change());
    }
};
