<?php
namespace Tests\Unit;
use App\Models\User;use App\Services\OxaPayService;use Tests\TestCase;
class PremiumMembershipTest extends TestCase {
 public function test_user_premium_status_uses_persisted_flag():void{$user=new User(['is_premium'=>false]);$this->assertFalse($user->isPremium());$user->is_premium=true;$this->assertTrue($user->isPremium());}
 public function test_only_final_oxapay_status_is_success():void{$service=app(OxaPayService::class);$this->assertSame('pending',$service->normalizePaymentStatus('Paying'));$this->assertSame('success',$service->normalizePaymentStatus('Paid'));$this->assertSame('expired',$service->normalizePaymentStatus('Expired'));}
 public function test_premium_configuration_matches_membership_offer():void{$this->assertSame('88.98',config('premium.price_usd'));$this->assertSame(120,config('premium.payment_lifetime_minutes'));$this->assertSame(10,config('premium.deposit_bonus_percent'));$this->assertSame('1.5',config('premium.referral_bonus_multiplier'));}
}
