@extends('admin.layouts.app')
@section('title', 'Transactions')
@section('page-title', 'All Transactions')

@section('content')
<div class="bg-white rounded-xl shadow">
    <div class="px-6 py-4 border-b">
        <form action="{{ route('admin.transactions.index') }}" method="GET" class="flex gap-2 flex-wrap">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Reference or Telegram ID..."
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1 min-w-0 focus:ring-2 focus:ring-purple-500 outline-none">
            <select name="type" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">All Types</option>
                @foreach(['welcome_bonus','admin_credit','admin_debit','reinvestment','investment_payout','deposit','withdrawal'] as $type)
                    <option value="{{ $type }}" {{ request('type') === $type ? 'selected' : '' }}>{{ $type }}</option>
                @endforeach
            </select>
            <button type="submit" class="bg-purple-700 text-white px-4 py-2 rounded-lg text-sm">Search</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                <tr>
                    <th class="px-4 py-3 text-left">Reference</th>
                    <th class="px-4 py-3 text-left">Type</th>
                    <th class="px-4 py-3 text-left">Amount</th>
                    <th class="px-4 py-3 text-left">Balance After</th>
                    <th class="px-4 py-3 text-left">User</th>
                    <th class="px-4 py-3 text-left">Date</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($transactions as $txn)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ Str::limit($txn->reference, 30) }}</td>
                    <td class="px-4 py-3"><span class="bg-gray-100 text-gray-700 text-xs px-2 py-1 rounded">{{ $txn->type }}</span></td>
                    <td class="px-4 py-3 font-mono text-xs {{ (float)$txn->amount >= 0 ? 'text-green-600' : 'text-red-600' }}">
                        {{ (float)$txn->amount >= 0 ? '+' : '' }}{{ number_format((float)$txn->amount, 8) }}
                    </td>
                    <td class="px-4 py-3 font-mono text-xs">{{ number_format((float)$txn->balance_after, 4) }}</td>
                    <td class="px-4 py-3 text-xs text-gray-600">{{ $txn->user->first_name ?? $txn->telegram_id }}</td>
                    <td class="px-4 py-3 text-xs text-gray-400">{{ $txn->created_at->format('Y-m-d H:i') }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">No transactions found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-6 py-4 border-t">{{ $transactions->links() }}</div>
</div>
@endsection
