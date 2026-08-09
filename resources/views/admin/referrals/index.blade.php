@extends('admin.layouts.app')
@section('title', 'Referral Overview')
@section('page-title', 'Referral Overview')

@section('content')

{{-- Stats row --}}
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow p-5">
        <p class="text-xs text-gray-500 uppercase mb-1">Users With Referrer</p>
        <p class="text-2xl font-bold text-purple-700">{{ number_format($totalWithReferrer) }}</p>
    </div>
    <div class="bg-white rounded-xl shadow p-5">
        <p class="text-xs text-gray-500 uppercase mb-1">Referral Records</p>
        <p class="text-2xl font-bold text-purple-700">{{ number_format($totalReferralRecords) }}</p>
    </div>
    <div class="bg-white rounded-xl shadow p-5">
        <p class="text-xs text-gray-500 uppercase mb-1">Referral Status</p>
        <p class="text-lg font-bold {{ $referralStatus === 'active' ? 'text-green-600' : 'text-red-500' }}">
            {{ ucfirst($referralStatus) }}
        </p>
    </div>
    <div class="bg-white rounded-xl shadow p-5">
        <p class="text-xs text-gray-500 uppercase mb-1">Commission on Deposit</p>
        <p class="text-lg font-bold {{ $commissionOnDeposit === 'yes' ? 'text-green-600' : 'text-gray-500' }}">
            {{ strtoupper($commissionOnDeposit) }}
        </p>
    </div>
    <div class="bg-white rounded-xl shadow p-5">
        <p class="text-xs text-gray-500 uppercase mb-1">Instant Bonus / Referral</p>
        <p class="text-lg font-bold {{ $instantBonus > 0 ? 'text-green-600' : 'text-gray-400' }}">
            {{ $instantBonus > 0 ? rtrim(rtrim(number_format($instantBonus, 8), '0'), '.') . ' TRX' : 'Disabled' }}
        </p>
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6">

    {{-- Top Referrers --}}
    <div class="bg-white rounded-xl shadow">
        <div class="px-6 py-4 border-b flex items-center justify-between">
            <h3 class="font-semibold text-gray-700">Top Referrers</h3>
            <span class="text-xs text-gray-400">by direct referrals</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">#</th>
                        <th class="px-4 py-2 text-left">User</th>
                        <th class="px-4 py-2 text-left">Referral Code</th>
                        <th class="px-4 py-2 text-right">Direct</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($topReferrers as $i => $ref)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-gray-400 text-xs">{{ $i + 1 }}</td>
                        <td class="px-4 py-2">
                            <a href="{{ route('admin.users.show', $ref) }}" class="text-purple-700 hover:underline font-medium">
                                {{ $ref->first_name }} {{ $ref->last_name }}
                            </a>
                            @if($ref->username)
                                <span class="text-gray-400 text-xs ml-1">{{ '@'.$ref->username }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 font-mono text-xs text-gray-600">{{ $ref->referral_code }}</td>
                        <td class="px-4 py-2 text-right font-semibold text-purple-700">{{ $ref->referrals_count }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No referrals yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- User Search --}}
    <div class="bg-white rounded-xl shadow">
        <div class="px-6 py-4 border-b">
            <h3 class="font-semibold text-gray-700 mb-3">User Referral Search</h3>
            <form method="GET" action="{{ route('admin.referrals.index') }}" class="flex gap-2">
                <input type="text" name="search" value="{{ $search }}"
                    placeholder="Name, username, Telegram ID or referral code…"
                    class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <button type="submit"
                    class="bg-purple-700 hover:bg-purple-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition">
                    Search
                </button>
            </form>
        </div>

        @if($users !== null)
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">User</th>
                        <th class="px-4 py-2 text-left">Code</th>
                        <th class="px-4 py-2 text-left">Referred By</th>
                        <th class="px-4 py-2 text-right">Direct</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($users as $u)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <a href="{{ route('admin.users.show', $u) }}" class="text-purple-700 hover:underline font-medium">
                                {{ $u->first_name }} {{ $u->last_name }}
                            </a>
                            <div class="text-xs text-gray-400">{{ $u->telegram_id }}</div>
                        </td>
                        <td class="px-4 py-2 font-mono text-xs text-gray-600">{{ $u->referral_code }}</td>
                        <td class="px-4 py-2 text-xs text-gray-600">
                            @if($u->referralParent)
                                <a href="{{ route('admin.users.show', $u->referralParent) }}" class="text-purple-600 hover:underline">
                                    {{ $u->referralParent->first_name }} {{ $u->referralParent->last_name }}
                                </a>
                                <div class="text-gray-400 font-mono">{{ $u->referralParent->referral_code }}</div>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right font-semibold text-purple-700">{{ $u->referrals_count }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">No users found for "{{ $search }}".</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @else
        <div class="px-6 py-8 text-center text-gray-400 text-sm">
            Enter a name, username, Telegram ID, or referral code above to search users.
        </div>
        @endif
    </div>

</div>

@endsection
