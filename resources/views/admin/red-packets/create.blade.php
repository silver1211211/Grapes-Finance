@extends('admin.layouts.app')
@section('title', 'Add Red Packet')
@section('page-title', 'Add Red Packet')

@section('content')
<div class="max-w-xl">

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-sm mb-4 space-y-1">
            @foreach($errors->all() as $e) <div>• {{ $e }}</div> @endforeach
        </div>
    @endif

    <form action="{{ route('admin.red-packets.store') }}" method="POST"
          class="bg-white rounded-xl shadow p-6 space-y-5">
        @csrf

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">From Name <span class="text-red-400">*</span></label>
            <input type="text" name="from_name" value="{{ old('from_name') }}"
                   placeholder="Earn 10TON by Referral"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
            <p class="text-xs text-gray-400 mt-1">Shown as: "From: <em>value</em>"</p>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Display Balance <span class="text-red-400">*</span></label>
                <input type="number" step="0.00000001" name="display_balance" value="{{ old('display_balance', '0') }}"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-1">Cosmetic — not a real transfer</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Currency <span class="text-red-400">*</span></label>
                <input type="text" name="display_currency" value="{{ old('display_currency', 'TON') }}"
                       placeholder="TON"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Total Claims <span class="text-red-400">*</span></label>
                <input type="number" name="total_count" value="{{ old('total_count', 25) }}" min="1" max="10000"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-1">How many users can claim</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Expires In (hours) <span class="text-red-400">*</span></label>
                <input type="number" name="expires_hours" value="{{ old('expires_hours', 24) }}" min="1" max="720"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Claim URL <span class="text-gray-400 font-normal">(optional)</span></label>
            <input type="url" name="claim_url" value="{{ old('claim_url') }}"
                   placeholder="Leave blank to auto-generate bot deep link"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
            <p class="text-xs text-gray-400 mt-1">
                Leave blank → users claim via our bot (TRX distributed randomly from pool).<br>
                Or enter an external URL to redirect users to another bot/site.
            </p>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Total TRX Reward Pool <span class="text-red-400">*</span></label>
            <input type="number" step="0.00000001" name="reward_trx" value="{{ old('reward_trx', '0') }}" min="0"
                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
            <p class="text-xs text-gray-400 mt-1">
                Total TRX to distribute across all claimants. Each user receives a <strong>random portion</strong>
                (lucky-money style — not a fixed equal split). E.g. 50 TRX ÷ 20 users = random amounts summing to 50.
            </p>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <option value="active" {{ old('status', 'active') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="inactive" {{ old('status') === 'inactive' ? 'selected' : '' }}>Inactive (waiting list)</option>
            </select>
        </div>

        <div class="flex gap-3 pt-2">
            <button type="submit"
                    class="bg-purple-700 hover:bg-purple-800 text-white px-6 py-2.5 rounded-lg text-sm font-medium transition">
                Create Red Packet
            </button>
            <a href="{{ route('admin.red-packets.index') }}"
               class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-6 py-2.5 rounded-lg text-sm font-medium transition">
                Cancel
            </a>
        </div>
    </form>
</div>
@endsection
