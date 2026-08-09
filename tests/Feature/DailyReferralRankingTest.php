<?php

namespace Tests\Feature;

use App\Services\ReferralService;
use App\Services\SettingsService;
use App\Services\TransactionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DailyReferralRankingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('bot_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->nullable();
            $table->string('group')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('telegram_id')->unique();
            $table->string('username')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
        });

        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type');
            $table->decimal('amount', 20, 8);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('bot_settings');

        parent::tearDown();
    }

    public function test_it_returns_an_empty_daily_ranking_when_no_one_earned_referral_income(): void
    {
        $ranking = $this->service()->getDailyRanking(Carbon::parse('2026-08-03 12:00:00', 'UTC'));

        $this->assertTrue($ranking['leaders']->isEmpty());
        $this->assertGreaterThan(0, $ranking['seconds_remaining']);
    }

    public function test_it_ranks_only_positive_referral_earnings_from_the_current_day(): void
    {
        DB::table('users')->insert([
            ['id' => 1, 'telegram_id' => '101', 'username' => 'grape_one', 'first_name' => null, 'last_name' => null],
            ['id' => 2, 'telegram_id' => '202', 'username' => 'grape_two', 'first_name' => null, 'last_name' => null],
        ]);

        DB::table('transactions')->insert([
            ['user_id' => 1, 'type' => 'referral_bonus', 'amount' => 2.5, 'created_at' => '2026-08-03 08:00:00', 'updated_at' => '2026-08-03 08:00:00'],
            ['user_id' => 1, 'type' => 'referral_commission', 'amount' => 1.5, 'created_at' => '2026-08-03 09:00:00', 'updated_at' => '2026-08-03 09:00:00'],
            ['user_id' => 2, 'type' => 'referral_bonus', 'amount' => 3.0, 'created_at' => '2026-08-03 10:00:00', 'updated_at' => '2026-08-03 10:00:00'],
            ['user_id' => 2, 'type' => 'deposit', 'amount' => 99, 'created_at' => '2026-08-03 10:00:00', 'updated_at' => '2026-08-03 10:00:00'],
            ['user_id' => 2, 'type' => 'referral_bonus', 'amount' => 20, 'created_at' => '2026-08-02 10:00:00', 'updated_at' => '2026-08-02 10:00:00'],
        ]);

        $leaders = $this->service()
            ->getDailyRanking(Carbon::parse('2026-08-03 12:00:00', 'UTC'))['leaders'];

        $this->assertCount(2, $leaders);
        $this->assertSame('grape_one', $leaders[0]->username);
        $this->assertSame(4.0, (float) $leaders[0]->referral_earnings);
        $this->assertSame('grape_two', $leaders[1]->username);
        $this->assertSame(3.0, (float) $leaders[1]->referral_earnings);
    }

    private function service(): ReferralService
    {
        return new ReferralService(
            $this->createMock(TransactionService::class),
            app(SettingsService::class),
        );
    }
}
