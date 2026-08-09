<?php
namespace App\Jobs;
use App\Services\WithdrawalPayoutService;use Illuminate\Bus\Queueable;use Illuminate\Contracts\Queue\ShouldQueue;use Illuminate\Foundation\Bus\Dispatchable;use Illuminate\Queue\InteractsWithQueue;use Illuminate\Queue\SerializesModels;
class ConfirmTronWithdrawalJob implements ShouldQueue {use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;public int $tries=40;public function __construct(public int $withdrawalId){}public function backoff():array{return [15,30,60,120,300];}public function handle(WithdrawalPayoutService $s):void{if(!$s->confirm($this->withdrawalId))$this->release(30);}}
