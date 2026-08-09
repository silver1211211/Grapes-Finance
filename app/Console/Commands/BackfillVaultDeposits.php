<?php

namespace App\Console\Commands;

use App\Models\Deposit;
use App\Models\User;
use App\Services\VaultService;
use Illuminate\Console\Command;

class BackfillVaultDeposits extends Command
{
    protected $signature='vault:backfill-deposits';
    protected $description='Idempotently add the 200% Vault lock for historical confirmed deposits';

    public function handle(VaultService $vault):int
    {
        $processed=0;$credited=0.0;
        Deposit::where('status','success')->where('credited',true)->where('amount','>',0)->orderBy('id')->chunkById(200,function($deposits)use($vault,&$processed,&$credited){
            $users=User::whereIn('id',$deposits->pluck('user_id')->unique())->get()->keyBy('id');
            foreach($deposits as $deposit){$user=$users->get($deposit->user_id);if(!$user)continue;$credited+=$vault->accrueDeposit($user,(float)$deposit->amount,$deposit->id);$processed++;}
        });
        $this->info("Vault backfill checked {$processed} deposits; newly locked ".rtrim(rtrim(number_format($credited,8,'.',''),'0'),'.')." TRX.");
        return self::SUCCESS;
    }
}
