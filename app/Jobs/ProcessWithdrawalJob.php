<?php
namespace App\Jobs;
use App\Services\WithdrawalPayoutService;
use Illuminate\Bus\Queueable;use Illuminate\Contracts\Queue\ShouldQueue;use Illuminate\Foundation\Bus\Dispatchable;use Illuminate\Queue\InteractsWithQueue;use Illuminate\Queue\SerializesModels;
class ProcessWithdrawalJob implements ShouldQueue {use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;public int $tries=4;public array $backoff=[30,120,300];public function __construct(public int $withdrawalId,public string $source,public string $admin,public ?string $chatId=null){}public function handle(WithdrawalPayoutService $service):void{$service->process($this->withdrawalId,$this->source,$this->admin,$this->chatId);}}
