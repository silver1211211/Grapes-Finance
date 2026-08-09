<?php
namespace App\Console\Commands;

use App\Models\TreasurySnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneOperationalData extends Command
{
    protected $signature = 'app:prune-operational-data';
    protected $description = 'Remove expired framework records and old high-frequency treasury snapshots';

    public function handle(): int
    {
        $sessions = DB::table('sessions')->where('last_activity', '<', now()->subDays(7)->timestamp)->delete();
        $cache = DB::table('cache')->where('expiration', '<', now()->timestamp)->delete();
        $snapshots = TreasurySnapshot::where('created_at', '<', now()->subDays(7))->delete();
        $this->info("Pruned {$sessions} sessions, {$cache} cache entries, and {$snapshots} treasury snapshots.");
        return self::SUCCESS;
    }
}
