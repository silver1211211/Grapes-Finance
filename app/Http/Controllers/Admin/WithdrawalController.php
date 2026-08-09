<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Withdrawal;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;
use App\Jobs\ProcessWithdrawalJob;
use App\Models\WithdrawalBatch;
use App\Services\TreasuryService;
use App\Support\TrxAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WithdrawalController extends Controller
{
    public function __construct(private WithdrawalService $withdrawalService, private TreasuryService $treasury) {}

    public function index(Request $request)
    {
        $query = Withdrawal::with('user')->latest();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                  ->orWhere('telegram_id', 'like', "%{$search}%")
                  ->orWhere('wallet_address', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $withdrawals = $query->paginate(25)->withQueryString();

        $treasury = $this->treasury->summary();
        return view('admin.withdrawals.index', compact('withdrawals', 'treasury'));
    }

    public function approve(Request $request, Withdrawal $withdrawal)
    {
        $this->validatePayoutPassword($request);

        if ($withdrawal->status !== 'pending') {
            return back()->withErrors(['status' => 'Can only approve pending withdrawals.']);
        }

        try {
            ProcessWithdrawalJob::dispatch($withdrawal->id, 'web_admin', (string) session('admin_id', 'web'));
            return back()->with('success', 'Withdrawal queued for secure TRX payout.');
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }
    }

    public function reject(Withdrawal $withdrawal)
    {
        if ($withdrawal->status !== 'pending') {
            return back()->withErrors(['status' => 'Can only reject pending withdrawals.']);
        }

        try {
            $this->withdrawalService->rejectWithdrawal($withdrawal);
            return back()->with('success', 'Withdrawal rejected.');
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }
    }

    public function batch(Request $request)
    {
        $this->validatePayoutPassword($request);
        $ids = array_values(array_unique($request->validate(['withdrawals'=>['required','array','min:1'],'withdrawals.*'=>['integer']])['withdrawals']));
        $batch = DB::transaction(function () use ($ids) {
            $rows = Withdrawal::whereIn('id',$ids)->lockForUpdate()->get();
            if ($rows->count() !== count($ids) || $rows->contains(fn($w)=>$w->status!=='pending'||$w->withdrawal_batch_id)) throw new \RuntimeException('One or more withdrawals are no longer eligible.');
            $required = $rows->sum('payout_sun'); $summary=$this->treasury->summary();
            if ($required > $summary['available_sun']) throw new \RuntimeException('Insufficient available treasury balance after reservations and safety reserve.');
            $batch=WithdrawalBatch::create(['reference'=>(string)Str::uuid(),'source'=>'web_admin','admin_identifier'=>(string)session('admin_id','web'),'total_items'=>$rows->count(),'total_payout_sun'=>$required]);
            Withdrawal::whereIn('id',$ids)->update(['withdrawal_batch_id'=>$batch->id]); return $batch;
        });
        Withdrawal::where('withdrawal_batch_id',$batch->id)->pluck('id')->each(fn($id)=>ProcessWithdrawalJob::dispatch($id,'web_admin',(string)session('admin_id','web')));
        return back()->with('success',"Batch {$batch->reference} queued with {$batch->total_items} withdrawals.");
    }

    public function statuses(Request $request) { return response()->json(['withdrawals'=>Withdrawal::whereIn('id',$request->input('ids',[]))->get(['id','status','txid','failure_description']),'summary'=>$this->treasury->summary()]); }

    private function validatePayoutPassword(Request $request): void
    {
        $request->validate(['payout_password' => ['required', 'string']]);
        $hash = (string) config('treasury.admin_password_hash', '');

        if ($hash === '' || !Hash::check((string) $request->input('payout_password'), $hash)) {
            throw ValidationException::withMessages(['payout_password' => 'Incorrect payout password.']);
        }
    }
}
