<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;use Illuminate\Support\Facades\Hash;
class HashWithdrawalAdminPassword extends Command {protected $signature='withdrawals:hash-admin-password';protected $description='Prompt securely and generate the payout-admin password hash';public function handle():int{$password=$this->secret('Payout admin password');$confirmation=$this->secret('Confirm payout admin password');if(!$password||!hash_equals($password,$confirmation)){$this->error('Passwords did not match.');return self::FAILURE;}$this->line(Hash::make($password));$password=$confirmation=null;$this->warn('Store this hash as WITHDRAWAL_ADMIN_PASSWORD_HASH. Do not store the plaintext password.');return self::SUCCESS;}}
