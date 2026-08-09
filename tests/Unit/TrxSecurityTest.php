<?php
namespace Tests\Unit;
use App\Support\TronAddress;use App\Support\TrxAmount;use InvalidArgumentException;use PHPUnit\Framework\Attributes\DataProvider;use PHPUnit\Framework\TestCase;
class TrxSecurityTest extends TestCase {
 public function test_exact_sun_conversion():void{$this->assertSame(1,TrxAmount::toSun('0.000001'));$this->assertSame(2_000_000,TrxAmount::toSun('2'));$this->assertSame(12_345_678,TrxAmount::toSun('12.345678'));$this->assertSame('12.345678',TrxAmount::fromSun(12_345_678));$this->assertSame('2',TrxAmount::fromSun(2_000_000));}
 public function test_more_than_six_decimals_is_rejected():void{$this->expectException(InvalidArgumentException::class);TrxAmount::toSun('1.0000001');}
 public function test_known_tron_base58check_address_is_valid():void{$this->assertTrue(TronAddress::isValid('T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwb'));}
 #[DataProvider('invalidAddresses')] public function test_invalid_tron_addresses_are_rejected(?string $address):void{$this->assertFalse(TronAddress::isValid($address));}
 public static function invalidAddresses():array{return [[''],[null],['T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwa'],['A9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwb'],['T-short'],['T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWw0']];}
}
