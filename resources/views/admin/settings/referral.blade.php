@extends('admin.layouts.app')
@section('title', 'Referral Settings')
@section('page-title', 'Referral Settings')

@section('content')
<div class="max-w-3xl space-y-6">

    <div class="bg-white rounded-xl shadow p-6">
        <form action="{{ route('admin.settings.referral.update') }}" method="POST" class="space-y-6">
            @csrf

            {{-- Level table: Commission % + Instant Bonus per level --}}
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-3">Commission &amp; Instant Bonus Per Level</h3>
                <p class="text-xs text-gray-400 mb-4">
                    <strong>Deposit commission %</strong> — percentage of deposit credited when a team member deposits (not active yet).<br>
                    <strong>Instant signup bonus (TRX)</strong> — credited immediately when someone at that level joins via your link. Set to 0 to disable.
                </p>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-gray-500 uppercase border-b">
                                <th class="pb-2 pr-4">Level</th>
                                <th class="pb-2 pr-4">Deposit Commission (%)</th>
                                <th class="pb-2">Instant Signup Bonus (TRX)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @php
                                $commissionDefaults = [1=>'5', 2=>'3', 3=>'2', 4=>'1', 5=>'0.5'];
                                $bonusDefaults = [1=>'0.1', 2=>'0.01', 3=>'0.005', 4=>'0.001', 5=>'0.001'];
                            @endphp
                            @foreach(range(1,5) as $level)
                            <tr>
                                <td class="py-3 pr-4 font-semibold text-purple-700">{{ $level }}°</td>
                                <td class="py-3 pr-4">
                                    <div class="relative max-w-[140px]">
                                        <input type="number" name="referral_level_{{ $level }}_percent"
                                            value="{{ $settings['referral_level_' . $level . '_percent'] ?? $commissionDefaults[$level] }}"
                                            step="0.01" min="0" max="100" required
                                            class="w-full border border-gray-300 rounded-lg pl-3 pr-8 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs">%</span>
                                    </div>
                                </td>
                                <td class="py-3">
                                    <div class="relative max-w-[160px]">
                                        <input type="number" name="referral_instant_bonus_level_{{ $level }}"
                                            value="{{ $settings['referral_instant_bonus_level_' . $level] ?? $bonusDefaults[$level] }}"
                                            step="0.00000001" min="0" required
                                            class="w-full border border-gray-300 rounded-lg pl-3 pr-12 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs">TRX</span>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Status & Commission Toggle --}}
            <div class="pt-4 border-t border-gray-100 grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Referral Status</label>
                    <select name="referral_status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="active" {{ $settings['referral_status'] === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $settings['referral_status'] === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Commission on Deposit</label>
                    <select name="referral_commission_on_deposit" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="yes" {{ $settings['referral_commission_on_deposit'] === 'yes' ? 'selected' : '' }}>Yes</option>
                        <option value="no" {{ $settings['referral_commission_on_deposit'] === 'no' ? 'selected' : '' }}>No</option>
                    </select>
                </div>
            </div>

            <button type="submit"
                class="w-full bg-purple-700 hover:bg-purple-800 text-white px-6 py-2.5 rounded-lg text-sm font-semibold transition">
                Save Referral Settings
            </button>
        </form>
    </div>

    <div class="bg-blue-50 border border-blue-200 rounded-xl px-5 py-4 text-sm text-blue-800 space-y-1">
        <p class="font-semibold">How referral bonuses work</p>
        <p>• When a new user joins via your referral link, <strong>you</strong> earn the Level 1 instant bonus.</p>
        <p>• Your referrer earns the Level 2 bonus, their referrer earns Level 3, and so on up 5 levels.</p>
        <p>• Set any bonus to <strong>0</strong> to disable it for that level.</p>
        <p>• Deposit commission percentages will be paid out when the commission system is activated.</p>
    </div>

</div>
@endsection
