@extends('admin.layouts.app')
@section('title', 'Investments')
@section('page-title', 'Manage Investments')

@section('content')
<div class="bg-white rounded-xl shadow">
    <div class="px-6 py-4 border-b">
        <form action="{{ route('admin.investments.index') }}" method="GET" class="flex gap-2 flex-wrap">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Reference or Telegram ID..."
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1 min-w-0 focus:ring-2 focus:ring-purple-500 outline-none">
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">All Status</option>
                @foreach(['pending','paid','cancelled','failed'] as $s)
                    <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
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
                    <th class="px-4 py-3 text-left">User</th>
                    <th class="px-4 py-3 text-left">Plan</th>
                    <th class="px-4 py-3 text-left">Amount</th>
                    <th class="px-4 py-3 text-left">Return</th>
                    <th class="px-4 py-3 text-left">Due At</th>
                    <th class="px-4 py-3 text-left">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($investments as $inv)
                @php $colors = ['pending'=>'yellow','paid'=>'green','cancelled'=>'gray','failed'=>'red']; $c = $colors[$inv->status] ?? 'gray'; @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ Str::limit($inv->unique_reference, 25) }}</td>
                    <td class="px-4 py-3 text-xs">{{ $inv->user->first_name ?? $inv->telegram_id }}</td>
                    <td class="px-4 py-3 text-xs font-medium">{{ $inv->plan->name ?? '—' }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ number_format((float)$inv->amount, 4) }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-green-600">{{ number_format((float)$inv->expected_return, 4) }}</td>
                    <td class="px-4 py-3 text-xs {{ $inv->due_at->isPast() && $inv->status === 'pending' ? 'text-red-600 font-bold' : 'text-gray-500' }}">{{ $inv->due_at->format('Y-m-d H:i') }}</td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded text-xs bg-{{ $c }}-100 text-{{ $c }}-700">{{ ucfirst($inv->status) }}</span>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">No investments found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-6 py-4 border-t">{{ $investments->links() }}</div>
</div>
@endsection
