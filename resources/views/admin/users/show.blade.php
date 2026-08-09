@extends('admin.layouts.app')
@section('title', 'User Detail')
@section('page-title', 'User: ' . ($user->first_name ?? $user->telegram_id))

@section('content')
<div class="bg-white rounded-xl shadow p-5 mb-5 flex items-center justify-between gap-4">
    <div><div class="font-semibold text-gray-800">⭐ Premium Membership</div><div class="text-sm {{ $user->isPremium() ? 'text-amber-600' : 'text-gray-500' }}">{{ $user->isPremium() ? 'Premium Member • Lifetime access active' : 'Normal Member' }}</div></div>
    <form action="{{ route('admin.users.toggle-premium',$user) }}" method="POST">@csrf<button class="px-4 py-2 rounded-lg text-sm font-semibold {{ $user->isPremium() ? 'bg-red-600 text-white' : 'bg-amber-500 text-black' }}" onclick="return confirm('{{ $user->isPremium() ? 'Disable premium for this user?' : 'Activate lifetime premium for this user?' }}')">{{ $user->isPremium() ? 'Disable Premium' : 'Activate Premium' }}</button></form>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-4 gap-6">

    <!-- User Info Card -->
    <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h3 class="font-semibold text-gray-700 text-lg">Account Info</h3>
        <div class="space-y-2 text-sm">
            <div class="flex justify-between"><span class="text-gray-500">Name</span><span class="font-medium">{{ $user->first_name }} {{ $user->last_name }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Username</span><span>{{ $user->username ? '@'.$user->username : '—' }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Telegram ID</span><span class="font-mono text-xs">{{ $user->telegram_id }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Balance</span><span class="font-bold text-green-600">{{ number_format((float)$user->balance, 8) }} TRX</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Promo Points</span><span>{{ number_format((float)$user->promotional_points, 8) }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Referral Code</span><span class="font-mono text-xs">{{ $user->referral_code }}</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Channel</span>
                <span class="{{ $user->channel_joined ? 'text-green-600' : 'text-gray-400' }}">{{ $user->channel_joined ? 'Joined' : 'Not Joined' }}</span>
            </div>
            <div class="flex justify-between"><span class="text-gray-500">Bonus Claimed</span>
                <span>{{ $user->welcome_bonus_claimed ? 'Yes' : 'No' }}</span>
            </div>
            <div class="flex justify-between"><span class="text-gray-500">Status</span>
                <span class="px-2 py-0.5 rounded text-xs {{ $user->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">{{ ucfirst($user->status) }}</span>
            </div>
            <div class="flex justify-between"><span class="text-gray-500">Registered</span><span class="text-xs">{{ $user->created_at->format('Y-m-d H:i') }}</span></div>
        </div>

        <!-- Ban/Unban -->
        <div class="pt-3 border-t flex gap-2">
            @if($user->status === 'active')
                <form action="{{ route('admin.users.ban', $user) }}" method="POST" class="flex-1">
                    @csrf
                    <button type="button"
                        data-confirm="Ban {{ $user->first_name }}? They will be blocked from using the bot."
                        data-confirm-title="Ban User"
                        class="w-full bg-red-100 text-red-700 hover:bg-red-200 py-2 rounded-lg text-sm font-medium transition">Ban User</button>
                </form>
            @else
                <form action="{{ route('admin.users.unban', $user) }}" method="POST" class="flex-1">
                    @csrf
                    <button type="button"
                        data-confirm="Unban {{ $user->first_name }}? They will regain access to the bot."
                        data-confirm-title="Unban User"
                        class="w-full bg-green-100 text-green-700 hover:bg-green-200 py-2 rounded-lg text-sm font-medium transition">Unban User</button>
                </form>
            @endif
        </div>
    </div>

    <!-- Balance Management -->
    <div class="bg-white rounded-xl shadow p-6 space-y-5">
        <h3 class="font-semibold text-gray-700 text-lg">Balance Management</h3>

        <!-- Add Balance -->
        <form action="{{ route('admin.users.add-balance', $user) }}" method="POST" class="space-y-3">
            @csrf
            <p class="text-sm font-medium text-gray-600">Add Balance</p>
            <input type="number" name="amount" step="0.00000001" min="0.00000001" required placeholder="Amount (TRX)"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-green-400 outline-none">
            <input type="text" name="reason" required placeholder="Reason"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-green-400 outline-none">
            <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white py-2 rounded-lg text-sm font-medium transition">Add Balance</button>
        </form>

        <hr>

        <!-- Remove Balance -->
        <form action="{{ route('admin.users.remove-balance', $user) }}" method="POST" class="space-y-3">
            @csrf
            <p class="text-sm font-medium text-gray-600">Remove Balance</p>
            <input type="number" name="amount" step="0.00000001" min="0.00000001" required placeholder="Amount (TRX)"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-red-400 outline-none">
            <input type="text" name="reason" required placeholder="Reason"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-red-400 outline-none">
            <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white py-2 rounded-lg text-sm font-medium transition">Remove Balance</button>
        </form>
    </div>

    <!-- Withdrawal Limit -->
    <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h3 class="font-semibold text-gray-700 text-lg">Withdrawal Limit</h3>

        {{-- Current limit breakdown --}}
        <div class="bg-gray-50 rounded-lg p-3 space-y-1.5 text-xs text-gray-600 border border-gray-100">
            <div class="flex justify-between">
                <span>Deposit-based limit</span>
                <span class="font-mono font-medium">{{ number_format((float)$limitData['deposit_limit'], 4) }} TRX</span>
            </div>
            <div class="flex justify-between">
                <span>Affiliate boost</span>
                <span class="font-mono font-medium {{ $limitData['affiliate_boost_active'] ? 'text-green-600' : 'text-gray-400' }}">
                    +{{ number_format((float)$limitData['affiliate_boost'], 4) }} TRX
                </span>
            </div>
            <div class="flex justify-between">
                <span>Admin bonus</span>
                <span class="font-mono font-medium text-blue-600">+{{ number_format((float)$user->withdrawal_limit_bonus, 4) }} TRX</span>
            </div>
            <div class="flex justify-between border-t pt-1 mt-1 font-semibold text-gray-800">
                <span>Total limit</span>
                <span class="font-mono">{{ number_format((float)$limitData['total_withdrawal_limit'], 4) }} TRX</span>
            </div>
            <div class="flex justify-between text-gray-500">
                <span>Already withdrawn</span>
                <span class="font-mono">{{ number_format((float)$limitData['total_withdrawn'], 4) }} TRX</span>
            </div>
            <div class="flex justify-between font-bold {{ (float)$limitData['remaining_withdrawal_limit'] > 0 ? 'text-green-600' : 'text-red-500' }}">
                <span>Remaining</span>
                <span class="font-mono">{{ number_format((float)$limitData['remaining_withdrawal_limit'], 4) }} TRX</span>
            </div>
        </div>

        {{-- Increase limit form --}}
        @if(session('success') && str_contains(session('success'), 'limit'))
            <div class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-3 py-2 text-xs">{{ session('success') }}</div>
        @endif
        <form action="{{ route('admin.users.increase-limit', $user) }}" method="POST" class="space-y-3">
            @csrf
            <p class="text-sm font-medium text-gray-600">Increase Limit Bonus</p>
            <input type="number" name="amount" step="0.00000001" min="0.00000001" required
                   placeholder="Amount to add (TRX)"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400 outline-none">
            <input type="text" name="reason" required placeholder="Reason (e.g. VIP bonus)"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400 outline-none">
            <button type="submit"
                    class="w-full bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-lg text-sm font-medium transition">
                Increase Limit
            </button>
        </form>
    </div>

    <!-- Record Deposit -->
    <div class="bg-white rounded-xl shadow p-6 space-y-5">
        <h3 class="font-semibold text-gray-700 text-lg">Record Deposit</h3>
        <p class="text-xs text-gray-500 bg-blue-50 border border-blue-100 rounded-lg p-3">
            All deposits are auto-invested in the matching plan (135% return). Deposits <strong>≥ 3500 TRX</strong> also apply the <strong>300% promotion</strong>: the deposit × 4 is locked, and 135% of that is paid out.
        </p>
        <form action="{{ route('admin.users.record-deposit', $user) }}" method="POST" class="space-y-3">
            @csrf
            <input type="number" name="amount" step="0.00000001" min="0.00000001" required
                placeholder="Deposit Amount (TRX)"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400 outline-none">
            <input type="text" name="note" required placeholder="Note (e.g. TRX tx hash)"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-400 outline-none">
            <button type="submit"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-lg text-sm font-medium transition">
                Record Deposit
            </button>
        </form>
    </div>

    <!-- Recent Transactions -->
    <div class="bg-white rounded-xl shadow">
        <div class="px-6 py-4 border-b">
            <h3 class="font-semibold text-gray-700">Recent Transactions</h3>
        </div>
        <div class="overflow-y-auto max-h-96">
            <table class="w-full text-xs">
                <thead class="bg-gray-50 text-gray-500 uppercase">
                    <tr>
                        <th class="px-3 py-2 text-left">Type</th>
                        <th class="px-3 py-2 text-left">Amount</th>
                        <th class="px-3 py-2 text-left">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($user->transactions as $txn)
                    <tr>
                        <td class="px-3 py-2 text-gray-600">{{ $txn->type }}</td>
                        <td class="px-3 py-2 font-mono {{ (float)$txn->amount >= 0 ? 'text-green-600' : 'text-red-600' }}">
                            {{ (float)$txn->amount >= 0 ? '+' : '' }}{{ number_format((float)$txn->amount, 4) }}
                        </td>
                        <td class="px-3 py-2 text-gray-400">{{ $txn->created_at->format('m-d H:i') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="px-3 py-6 text-center text-gray-400">No transactions.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@endsection
