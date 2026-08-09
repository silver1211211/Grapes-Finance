<?php
namespace App\Jobs;use App\Services\TreasuryService;use Illuminate\Bus\Queueable;use Illuminate\Contracts\Queue\ShouldQueue;use Illuminate\Foundation\Bus\Dispatchable;use Illuminate\Queue\InteractsWithQueue;use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
class SyncTreasuryBalanceJob implements ShouldQueue {use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;public function handle(TreasuryService $s):void{$s->refresh();Artisan::call('trx:sync-rate');}}
