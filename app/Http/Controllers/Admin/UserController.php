<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\InvestmentService;
use App\Services\NotificationService;
use App\Services\TelegramService;
use App\Services\UserService;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;
use App\Services\PremiumService;

class UserController extends Controller
{
    public function __construct(private UserService $userService) {}

    public function index(Request $request)
    {
        $query = User::query();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('telegram_id', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('first_name', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $users = $query->latest()->paginate(20)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $user->load(['transactions' => fn($q) => $q->latest()->limit(20)]);
        $limitData = app(WithdrawalService::class)->calculateWithdrawalLimit($user);
        return view('admin.users.show', compact('user', 'limitData'));
    }

    public function addBalance(Request $request, User $user)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.00000001',
            'reason' => 'required|string|max:255',
        ]);

        $this->userService->addBalance(
            $user,
            (float) $request->amount,
            'admin_credit',
            "Admin credit: {$request->reason}"
        );

        return back()->with('success', "Added {$request->amount} TRX to {$user->first_name}'s balance.");
    }

    public function removeBalance(Request $request, User $user)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.00000001',
            'reason' => 'required|string|max:255',
        ]);

        try {
            $this->userService->subtractBalance(
                $user,
                (float) $request->amount,
                'admin_debit',
                "Admin debit: {$request->reason}"
            );
            return back()->with('success', "Removed {$request->amount} TRX from {$user->first_name}'s balance.");
        } catch (\RuntimeException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }
    }

    public function recordDeposit(Request $request, User $user)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.00000001',
            'note'   => 'required|string|max:500',
        ]);

        $amount        = (float) $request->amount;
        $telegram      = app(TelegramService::class);
        $investmentSvc = app(InvestmentService::class);
        $notif         = app(NotificationService::class);

        if ($amount >= 3500) {
            $investment = $investmentSvc->createDepositPromotion($user, $amount);

            $promoted = number_format($amount * 4, 2);
            $payout   = number_format($amount * 4 * 1.35, 2);

            $telegram->sendMessage($user->telegram_id, $investmentSvc->depositInvestmentMessage($investment));
            $notif->sendDepositNotification($investment, $user);
            $notif->sendDepositAutoInvestNotification($investment, $user);

            return back()->with('success',
                "Deposit of {$amount} TRX recorded with 300% promotion. {$promoted} TRX invested → {$payout} TRX payout in {$investment->duration_hours}h."
            );
        }

        // Regular deposit — auto-invest in matching plan
        $investment = $investmentSvc->createRegularDeposit($user, $amount);

        $plan   = $investment->plan;
        $payout = number_format((float) $investment->expected_return, 8);

        $telegram->sendMessage($user->telegram_id, $investmentSvc->depositInvestmentMessage($investment));
        $notif->sendDepositNotification($investment, $user);
        $notif->sendDepositAutoInvestNotification($investment, $user);

        return back()->with('success',
            "Deposit of {$amount} TRX invested in {$plan->name} → {$payout} TRX payout in {$plan->duration_hours}h."
        );
    }

    public function increaseWithdrawalLimit(Request $request, User $user)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.00000001',
            'reason' => 'required|string|max:255',
        ]);

        $amount = (float) $request->amount;
        $user->increment('withdrawal_limit_bonus', $amount);

        return back()->with('success',
            "Withdrawal limit increased by {$amount} TRX for {$user->first_name}. New bonus total: " .
            number_format((float) $user->fresh()->withdrawal_limit_bonus, 4) . " TRX."
        );
    }

    public function togglePremium(User $user, PremiumService $premium)
    {
        if($user->isPremium()){$premium->deactivate($user);$message="Premium membership disabled for {$user->first_name}.";}else{$premium->activate($user,'admin');$message="Lifetime Premium membership activated for {$user->first_name}.";}
        return back()->with('success',$message);
    }

    public function ban(User $user)
    {
        $user->update(['status' => 'banned']);
        return back()->with('success', "User {$user->first_name} has been banned.");
    }

    public function unban(User $user)
    {
        $user->update(['status' => 'active']);
        return back()->with('success', "User {$user->first_name} has been unbanned.");
    }

    public function destroy(User $user)
    {
        $name = $user->first_name ?: $user->telegram_id;
        $user->delete();
        return redirect()->route('admin.users.index')
            ->with('success', "User {$name} has been deleted.");
    }
}
