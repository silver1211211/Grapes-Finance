@extends('admin.layouts.app')
@section('title', 'Deposits')
@section('page-title', 'Manage Deposits')

@section('content')
<div class="bg-white rounded-xl shadow">

    {{-- Search / filter bar --}}
    <div class="px-6 py-4 border-b">
        <form action="{{ route('admin.deposits.index') }}" method="GET" class="flex gap-2 flex-wrap">
            <input type="text" name="search" value="{{ request('search') }}"
                placeholder="Reference, Telegram ID, or Track ID..."
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1 min-w-0 focus:ring-2 focus:ring-purple-500 outline-none">

            <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">All Status</option>
                @foreach(['pending','success','failed','cancelled','expired'] as $s)
                    <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                @endforeach
            </select>

            <input type="text" name="coin" value="{{ request('coin') }}" placeholder="Coin (e.g. TRX)"
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm w-28 focus:ring-2 focus:ring-purple-500 outline-none">

            <button type="submit" class="bg-purple-700 text-white px-4 py-2 rounded-lg text-sm font-medium">Search</button>
            @if(request()->hasAny(['search','status','coin']))
                <a href="{{ route('admin.deposits.index') }}" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600 hover:bg-gray-50">Clear</a>
            @endif
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                <tr>
                    <th class="px-4 py-3 text-left">Reference</th>
                    <th class="px-4 py-3 text-left">Track ID</th>
                    <th class="px-4 py-3 text-left">User</th>
                    <th class="px-4 py-3 text-left">Telegram ID</th>
                    <th class="px-4 py-3 text-left">Amount</th>
                    <th class="px-4 py-3 text-left">Coin</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3 text-left">Credited</th>
                    <th class="px-4 py-3 text-left">Date</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($deposits as $deposit)
                @php
                    $statusColors = [
                        'pending'   => 'yellow',
                        'success'   => 'green',
                        'failed'    => 'red',
                        'cancelled' => 'gray',
                        'expired'   => 'orange',
                    ];
                    $c = $statusColors[$deposit->status] ?? 'gray';
                @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-mono text-xs text-gray-500 max-w-[140px] truncate" title="{{ $deposit->reference }}">
                        {{ Str::limit($deposit->reference, 22) }}
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-500">
                        {{ $deposit->oxapay_track_id ? Str::limit($deposit->oxapay_track_id, 16) : '—' }}
                    </td>
                    <td class="px-4 py-3 text-xs">
                        @if($deposit->user)
                            <a href="{{ route('admin.users.show', $deposit->user) }}" class="text-purple-600 hover:underline">
                                {{ $deposit->user->first_name }} {{ $deposit->user->last_name }}
                            </a>
                        @else
                            <span class="text-gray-400">Deleted</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $deposit->telegram_id }}</td>
                    <td class="px-4 py-3 font-mono text-xs font-semibold">{{ number_format((float)$deposit->amount, 8) }}</td>
                    <td class="px-4 py-3 text-xs font-medium">{{ $deposit->currency }}</td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded text-xs bg-{{ $c }}-100 text-{{ $c }}-700 font-medium">
                            {{ ucfirst($deposit->status) }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($deposit->credited)
                            <span class="text-green-600 font-bold text-xs">✓ Yes</span>
                        @else
                            <span class="text-gray-400 text-xs">No</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-400 whitespace-nowrap">{{ $deposit->created_at->format('Y-m-d H:i') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="px-4 py-8 text-center text-gray-400">No deposits found.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="px-6 py-4 border-t">{{ $deposits->links() }}</div>
</div>
@endsection
