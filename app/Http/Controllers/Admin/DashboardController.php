<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Transaction;
use App\Models\Deposit;
use App\Models\Withdrawal;
use App\Models\Investment;
use App\Services\SettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function index(SettingsService $settings)
    {
        $timezone = (string) $settings->get('admin_timezone', config('app.timezone'));
        $todayStartUtc = Carbon::now($timezone)->startOfDay()->utc();

        $stats = Cache::remember(
            'admin_dashboard_stats:' . $timezone . ':' . $todayStartUtc->timestamp,
            now()->addSeconds(15),
            fn (): array => [
                'total_users' => User::count(),
                'joined_today' => User::where('created_at', '>=', $todayStartUtc)->count(),
                'active_users' => User::where('status', 'active')->whereNotIn('bot_access_status', ['blocked', 'deleted'])->count(),
                'banned_users' => User::where('status', 'banned')->count(),
                'total_balance' => User::sum('balance'),
                'total_deposits' => Deposit::where('status', 'success')->sum('amount'),
                'total_withdrawals' => Withdrawal::whereIn('status', ['approved', 'paid'])->sum('amount'),
                'total_investments' => Investment::sum('amount'),
                'pending_withdrawals' => Withdrawal::where('status', 'pending')->count(),
                'pending_investments' => Investment::where('status', 'pending')->count(),
            ]
        );

        $recent_users = User::latest()->limit(10)->get();
        $recent_transactions = Transaction::with('user')->latest()->limit(10)->get();

        return view('admin.dashboard', compact('stats', 'recent_users', 'recent_transactions'));
    }
}
