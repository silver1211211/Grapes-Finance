@extends('admin.layouts.app')
@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@section('content')

<!-- Stats Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
    @php
    $cards = [
        ['label' => 'Total Users',           'value' => number_format($stats['total_users']), 'subtext' => number_format($stats['joined_today']) . ' joined today', 'color' => 'blue', 'icon' => 'fa-users'],
        ['label' => 'Active Users',          'value' => number_format($stats['active_users']),         'color' => 'green',  'icon' => 'fa-user-check'],
        ['label' => 'Total Balance (TRX)',   'value' => number_format($stats['total_balance'], 4),     'color' => 'purple', 'icon' => 'fa-wallet'],
        ['label' => 'Total Deposits (TRX)',  'value' => number_format($stats['total_deposits'], 4),    'color' => 'yellow', 'icon' => 'fa-arrow-down'],
        ['label' => 'Total Withdrawals',     'value' => number_format($stats['total_withdrawals'], 4), 'color' => 'red',    'icon' => 'fa-arrow-up'],
        ['label' => 'Total Investments',     'value' => number_format($stats['total_investments'], 4), 'color' => 'indigo', 'icon' => 'fa-chart-line'],
        ['label' => 'Pending Withdrawals',   'value' => number_format($stats['pending_withdrawals']),  'color' => 'orange', 'icon' => 'fa-clock'],
        ['label' => 'Pending Investments',   'value' => number_format($stats['pending_investments']),  'color' => 'teal',   'icon' => 'fa-hourglass-half'],
    ];
    $colorMap = [
        'blue' => 'bg-blue-500', 'green' => 'bg-green-500', 'purple' => 'bg-purple-500',
        'yellow' => 'bg-yellow-500', 'red' => 'bg-red-500', 'indigo' => 'bg-indigo-500',
        'orange' => 'bg-orange-500', 'teal' => 'bg-teal-500',
    ];
    @endphp

    @foreach($cards as $card)
    <div class="bg-white rounded-xl shadow p-5 flex items-center gap-4 overflow-hidden">
        <div class="{{ $colorMap[$card['color']] }} text-white w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0">
            <i class="fas {{ $card['icon'] }}"></i>
        </div>
        <div class="min-w-0">
            <p class="text-2xl font-bold text-gray-800 truncate" title="{{ $card['value'] }}">{{ $card['value'] }}</p>
            <p class="text-sm text-gray-500 truncate">{{ $card['label'] }}</p>
            @if(!empty($card['subtext']))
                <p class="text-xs text-blue-600 mt-0.5 truncate">{{ $card['subtext'] }}</p>
            @endif
        </div>
    </div>
    @endforeach
</div>

<!-- Recent Users + Transactions -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

    <!-- Recent Users -->
    <div class="bg-white rounded-xl shadow">
        <div class="px-6 py-4 border-b flex items-center justify-between">
            <h3 class="font-semibold text-gray-700">Recent Users</h3>
            <a href="{{ route('admin.users.index') }}" class="text-purple-600 text-sm hover:underline">View all</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                    <tr>
                        <th class="px-4 py-3 text-left">User</th>
                        <th class="px-4 py-3 text-left">Balance</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Joined</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recent_users as $user)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800">{{ $user->first_name ?? 'Unknown' }}</div>
                            <div class="text-gray-400">{{ $user->username ? '@'.$user->username : $user->telegram_id }}</div>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">{{ number_format((float)$user->balance, 4) }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded text-xs {{ $user->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                                {{ ucfirst($user->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-400 text-xs">{{ $user->created_at->diffForHumans() }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No users yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Transactions -->
    <div class="bg-white rounded-xl shadow">
        <div class="px-6 py-4 border-b flex items-center justify-between">
            <h3 class="font-semibold text-gray-700">Recent Transactions</h3>
            <a href="{{ route('admin.transactions.index') }}" class="text-purple-600 text-sm hover:underline">View all</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                    <tr>
                        <th class="px-4 py-3 text-left">Type</th>
                        <th class="px-4 py-3 text-left">Amount</th>
                        <th class="px-4 py-3 text-left">User</th>
                        <th class="px-4 py-3 text-left">Time</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recent_transactions as $txn)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded text-xs bg-gray-100 text-gray-700">{{ $txn->type }}</span>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs {{ (float)$txn->amount >= 0 ? 'text-green-600' : 'text-red-600' }}">
                            {{ (float)$txn->amount >= 0 ? '+' : '' }}{{ number_format((float)$txn->amount, 4) }}
                        </td>
                        <td class="px-4 py-3 text-gray-500">{{ $txn->user->first_name ?? $txn->telegram_id }}</td>
                        <td class="px-4 py-3 text-gray-400 text-xs">{{ $txn->created_at->diffForHumans() }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No transactions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@endsection
