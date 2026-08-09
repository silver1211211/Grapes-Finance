@extends('admin.layouts.app')
@section('title', 'Demo Activity')
@section('page-title', 'Demo Activity Settings')

@section('content')
<div class="max-w-3xl space-y-6">

    @if(session('success'))
        <div class="bg-green-50 border border-green-300 text-green-800 px-5 py-3 rounded-lg text-sm flex items-start gap-2">
            <span class="mt-0.5">✅</span><span>{{ session('success') }}</span>
        </div>
    @endif

    @error('send')
        <div class="bg-red-50 border border-red-300 text-red-700 px-5 py-3 rounded-lg text-sm">⚠ {{ $message }}</div>
    @enderror

    {{-- ── Scheduler status ────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">

        {{-- Header row --}}
        <div class="px-6 py-3 flex flex-wrap items-center gap-4 text-sm">
            <div class="flex items-center gap-2">
                <span class="text-gray-500">Demo Activity:</span>
                @if($cfg['enabled'] === 'active')
                    <span class="px-2 py-0.5 bg-green-100 text-green-700 rounded text-xs font-semibold">Active</span>
                @else
                    <span class="px-2 py-0.5 bg-gray-100 text-gray-500 rounded text-xs font-semibold">Inactive</span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <span class="text-gray-500">Fake users:</span>
                <span class="font-semibold {{ $fakeUsers->count() === 0 ? 'text-red-500' : 'text-gray-700' }}">
                    {{ $fakeUsers->count() }}
                </span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-gray-500">Next run:</span>
                <span class="{{ $canSend['can'] ? 'text-green-600' : 'text-yellow-600' }} font-medium text-xs">
                    {{ $canSend['can'] ? '✓ Ready now' : $canSend['reason'] }}
                </span>
            </div>
            <div class="ml-auto text-xs text-gray-400">
                {{ now()->setTimezone($adminTimezone)->format('H:i:s') }} {{ $adminTimezone }}
            </div>
        </div>

        {{-- Per-type schedule table --}}
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                    <tr>
                        <th class="px-4 py-2 text-left">Type</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Interval</th>
                        <th class="px-4 py-2 text-right">Today</th>
                        <th class="px-4 py-2 text-left">Last Sent</th>
                        <th class="px-4 py-2 text-left">Next Send</th>
                        <th class="px-4 py-2 text-left">Ready?</th>
                        <th class="px-4 py-2 text-left"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach(['deposit' => '🍇', 'withdrawal' => '✅', 'reinvest' => '🍷'] as $type => $emoji)
                    @php
                        $s = $typeSchedule[$type];
                        $iLabel = match($s['interval_type']) {
                            'hourly' => $s['interval_value'] == 1 ? 'every 1 hr'  : "every {$s['interval_value']} hrs",
                            'daily'  => $s['interval_value'] == 1 ? 'every 1 day' : "every {$s['interval_value']} days",
                            default  => $s['interval_value'] == 1 ? 'every 1 min' : "every {$s['interval_value']} min",
                        };
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-semibold text-gray-700 capitalize">{{ $emoji }} {{ $type }}</td>
                        <td class="px-4 py-2.5">
                            @if($s['enabled'])
                                <span class="px-1.5 py-0.5 bg-green-100 text-green-700 rounded font-medium">on</span>
                            @else
                                <span class="px-1.5 py-0.5 bg-gray-100 text-gray-400 rounded">off</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-blue-600 font-medium">{{ $iLabel }}</td>
                        <td class="px-4 py-2.5 text-right font-mono {{ $s['limit_reached'] ? 'text-red-500 font-bold' : 'text-gray-700' }}">
                            {{ $s['sent_today'] }}<span class="text-gray-400">/{{ $s['daily_limit'] }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-gray-500 whitespace-nowrap">
                            @if($s['last_sent_at'])
                                @php $lastLocal = $s['last_sent_at']->copy()->setTimezone($adminTimezone); @endphp
                                <span title="{{ $lastLocal->format('Y-m-d H:i:s') }} {{ $adminTimezone }}">
                                    {{ $lastLocal->format('H:i:s') }}
                                    <span class="text-gray-400">({{ $lastLocal->diffForHumans() }})</span>
                                </span>
                            @else
                                <span class="text-gray-300">never</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            @if($s['next_send_at'])
                                @php $nextLocal = $s['next_send_at']->copy()->setTimezone($adminTimezone); @endphp
                                @if($s['next_send_at']->isPast())
                                    <span class="text-green-600 font-semibold">
                                        {{ $nextLocal->format('H:i:s') }}
                                        <span class="text-green-400 font-normal">(overdue)</span>
                                    </span>
                                @else
                                    <span class="text-gray-600">
                                        {{ $nextLocal->format('H:i:s') }}
                                        <span class="text-gray-400">(in {{ (int) ceil(now()->diffInMinutes($s['next_send_at'])) }}m)</span>
                                    </span>
                                @endif
                            @else
                                <span class="text-green-500 font-semibold">now</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 font-medium">
                            @if(!$s['enabled'])
                                <span class="text-gray-400">disabled</span>
                            @elseif($s['can'])
                                <span class="text-green-600">● ready</span>
                            @else
                                <span class="text-yellow-600" title="{{ $s['reason'] }}">⏳ {{ $s['reason'] }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">
                            <form action="{{ route('admin.demo-activity.reset-next-send', $type) }}" method="POST">
                                @csrf
                                <button type="submit" class="text-xs text-blue-500 hover:text-blue-700 hover:underline">reset</button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if(config('app.debug'))
        {{-- Debug panel — only visible when APP_DEBUG=true --}}
        <details class="group">
            <summary class="px-6 py-3 text-xs text-gray-400 cursor-pointer hover:text-gray-600 select-none list-none flex items-center gap-1">
                <svg class="w-3 h-3 group-open:rotate-90 transition-transform" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd"/></svg>
                🔍 Debug panel (APP_DEBUG=true)
            </summary>
            <div class="mx-6 mb-4 text-xs bg-gray-50 rounded-lg p-4 overflow-x-auto space-y-4">
                <div>
                    <p class="font-semibold text-gray-600 mb-2">Server info</p>
                    <div class="space-y-0.5 font-mono text-gray-700">
                        <p>App timezone: <strong>{{ $appTimezone }}</strong></p>
                        <p>Now (UTC): {{ now()->utc()->format('Y-m-d H:i:s') }}</p>
                        <p>Now (app TZ): {{ now()->format('Y-m-d H:i:s') }}</p>
                        <p>Today start (app TZ → stored as): {{ now()->startOfDay()->format('Y-m-d H:i:s') }}</p>
                    </div>
                </div>
                <div>
                    <p class="font-semibold text-gray-600 mb-2">All resolved settings</p>
                    <table class="w-full font-mono">
                        <tbody class="divide-y divide-gray-200">
                            @foreach($cfg as $k => $v)
                            <tr>
                                <td class="py-0.5 pr-6 text-gray-500 whitespace-nowrap">{{ $k }}</td>
                                <td class="py-0.5 text-gray-800">{{ is_array($v) ? json_encode($v) : $v }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-200 pt-3 text-gray-600 space-y-1.5 font-sans">
                    <p class="font-semibold text-yellow-700">⚠ Windows scheduler note</p>
                    <p>On Windows/Laragon the scheduler does <strong>not</strong> run automatically. You must either:</p>
                    <ul class="list-disc ml-4 space-y-1">
                        <li>Run <code class="bg-gray-200 px-1 rounded">php artisan schedule:work</code> in a terminal (keeps running)</li>
                        <li>Or add a Windows Task Scheduler entry every 1 min: <code class="bg-gray-200 px-1 rounded">php artisan schedule:run</code></li>
                    </ul>
                    <p class="mt-2">Test the command manually: <code class="bg-gray-200 px-1 rounded">php artisan demo-activity:send</code></p>
                </div>
            </div>
        </details>
        @endif

    </div>

    {{-- ══════════════════════════════════════════════════════════════════ --}}
    {{-- SETTINGS FORM                                                      --}}
    {{-- ══════════════════════════════════════════════════════════════════ --}}
    <form action="{{ route('admin.demo-activity.settings') }}" method="POST" class="space-y-6">
        @csrf

        {{-- ── A. Status ────────────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
            <div class="px-6 py-4">
                <h3 class="font-semibold text-gray-800">A. Status</h3>
                <p class="text-xs text-gray-400 mt-0.5">Master switch and per-type toggles.</p>
            </div>
            <div class="px-6 py-5 grid grid-cols-2 sm:grid-cols-4 gap-4">
                @foreach([
                    ['Demo Activity', 'demo_activity_enabled', $cfg['enabled']],
                    ['Fake Deposit',  'fake_deposit_enabled',  $cfg['deposit_enabled']],
                    ['Fake Withdrawal','fake_withdrawal_enabled',$cfg['withdrawal_enabled']],
                    ['Fake Reinvest', 'fake_reinvest_enabled',  $cfg['reinvest_enabled']],
                ] as [$label, $name, $val])
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ $label }}</label>
                    <select name="{{ $name }}" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="active"   {{ $val === 'active'   ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $val === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                @endforeach
            </div>
        </div>

        {{-- ── B. Schedule (per-type) ───────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
            <div class="px-6 py-4">
                <h3 class="font-semibold text-gray-800">B. Schedule — per type</h3>
                <p class="text-xs text-gray-400 mt-0.5">
                    Each type has its own daily limit and interval. The scheduler runs every minute and fires whichever type is ready.
                </p>
            </div>

            {{-- Deposits --}}
            <div class="px-6 py-5">
                <p class="text-sm font-semibold text-purple-700 mb-3">🍇 Deposits</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Per Day</label>
                        <input type="number" name="deposit_posts_per_day" min="1" step="1"
                            value="{{ old('deposit_posts_per_day', $cfg['deposit_posts_per_day']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Interval Type</label>
                        <select name="deposit_interval_type" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                            <option value="minutes" {{ $cfg['deposit_interval_type'] === 'minutes' ? 'selected' : '' }}>Minutes</option>
                            <option value="hourly"  {{ $cfg['deposit_interval_type'] === 'hourly'  ? 'selected' : '' }}>Hourly</option>
                            <option value="daily"   {{ $cfg['deposit_interval_type'] === 'daily'   ? 'selected' : '' }}>Daily</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Interval Value</label>
                        <input type="number" name="deposit_interval_value" min="0.01" step="0.001"
                            value="{{ old('deposit_interval_value', $cfg['deposit_interval_value']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                </div>
            </div>

            {{-- Withdrawals --}}
            <div class="px-6 py-5">
                <p class="text-sm font-semibold text-teal-700 mb-3">✅ Withdrawals</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Per Day</label>
                        <input type="number" name="withdrawal_posts_per_day" min="1" step="1"
                            value="{{ old('withdrawal_posts_per_day', $cfg['withdrawal_posts_per_day']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Interval Type</label>
                        <select name="withdrawal_interval_type" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                            <option value="minutes" {{ $cfg['withdrawal_interval_type'] === 'minutes' ? 'selected' : '' }}>Minutes</option>
                            <option value="hourly"  {{ $cfg['withdrawal_interval_type'] === 'hourly'  ? 'selected' : '' }}>Hourly</option>
                            <option value="daily"   {{ $cfg['withdrawal_interval_type'] === 'daily'   ? 'selected' : '' }}>Daily</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Interval Value</label>
                        <input type="number" name="withdrawal_interval_value" min="0.01" step="0.001"
                            value="{{ old('withdrawal_interval_value', $cfg['withdrawal_interval_value']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                </div>
            </div>

            {{-- Reinvests --}}
            <div class="px-6 py-5">
                <p class="text-sm font-semibold text-indigo-700 mb-3">🍷 Reinvests</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Per Day</label>
                        <input type="number" name="reinvest_posts_per_day" min="1" step="1"
                            value="{{ old('reinvest_posts_per_day', $cfg['reinvest_posts_per_day']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Interval Type</label>
                        <select name="reinvest_interval_type" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                            <option value="minutes" {{ $cfg['reinvest_interval_type'] === 'minutes' ? 'selected' : '' }}>Minutes</option>
                            <option value="hourly"  {{ $cfg['reinvest_interval_type'] === 'hourly'  ? 'selected' : '' }}>Hourly</option>
                            <option value="daily"   {{ $cfg['reinvest_interval_type'] === 'daily'   ? 'selected' : '' }}>Daily</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Interval Value</label>
                        <input type="number" name="reinvest_interval_value" min="0.01" step="0.001"
                            value="{{ old('reinvest_interval_value', $cfg['reinvest_interval_value']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                </div>
            </div>
        </div>

        {{-- ── C. Amount Ranges ─────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
            <div class="px-6 py-4">
                <h3 class="font-semibold text-gray-800">C. Amount Ranges</h3>
                <p class="text-xs text-gray-400 mt-0.5">Random amounts are generated within these min–max bounds per type.</p>
            </div>
            <div class="px-6 py-5 space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Deposit Min (TRX)</label>
                        <input type="number" name="fake_deposit_min_amount" step="0.01" min="0.01"
                            value="{{ old('fake_deposit_min_amount', $cfg['deposit_min']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Deposit Max (TRX)</label>
                        <input type="number" name="fake_deposit_max_amount" step="0.01" min="0.01"
                            value="{{ old('fake_deposit_max_amount', $cfg['deposit_max']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawal Min (TRX)</label>
                        <input type="number" name="fake_withdrawal_min_amount" step="0.01" min="0.01"
                            value="{{ old('fake_withdrawal_min_amount', $cfg['withdrawal_min']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawal Max (TRX)</label>
                        <input type="number" name="fake_withdrawal_max_amount" step="0.01" min="0.01"
                            value="{{ old('fake_withdrawal_max_amount', $cfg['withdrawal_max']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Reinvest Min (TRX)</label>
                        <input type="number" name="fake_reinvest_min_amount" step="0.01" min="0.01"
                            value="{{ old('fake_reinvest_min_amount', $cfg['reinvest_min']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <p class="text-xs text-gray-400 mt-1">🍷 &lt;300 · 🥤 300–800 · 🍾 800–2000 · 🍇 2000+</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Reinvest Max (TRX)</label>
                        <input type="number" name="fake_reinvest_max_amount" step="0.01" min="0.01"
                            value="{{ old('fake_reinvest_max_amount', $cfg['reinvest_max']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                </div>
                <div class="pt-2 border-t border-gray-100">
                    <div class="sm:w-1/2">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Demo Currency</label>
                        <input type="text" name="demo_currency" maxlength="10"
                            value="{{ old('demo_currency', $cfg['currency']) }}"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono">
                    </div>
                </div>
            </div>
        </div>

        {{-- Save button --}}
        <div class="flex justify-end">
            <button type="submit"
                class="flex items-center gap-2 bg-purple-700 hover:bg-purple-800 text-white px-6 py-2.5 rounded-lg text-sm font-semibold transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                Save Settings
            </button>
        </div>
    </form>

    {{-- ── TRX Rate (auto-synced) ───────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <div>
                <h3 class="font-semibold text-gray-800">TRX / USDT Rate</h3>
                <p class="text-xs text-gray-400 mt-0.5">Auto-synced every 1 minute. Used by all fake and real notifications.</p>
            </div>
        </div>
        <div class="px-6 py-4 flex flex-wrap items-center gap-6 text-sm">
            <div>
                <span class="text-gray-500">Current Rate:</span>
                <span class="ml-2 font-mono font-bold text-gray-800 text-base">{{ number_format((float)$cfg['trx_usd_rate'], 6) }}</span>
                <span class="text-gray-400 text-xs ml-1">USDT per TRX</span>
            </div>
            @if($rateSyncedAt)
            @php $syncedCar = \Carbon\Carbon::parse($rateSyncedAt); @endphp
            <div class="text-xs text-gray-400">
                Last synced: {{ $syncedCar->format('M d, H:i:s') }}
                <span class="ml-1">({{ $syncedCar->diffForHumans() }})</span>
            </div>
            @else
            <div class="text-xs text-yellow-600">⚠ Not synced yet — waiting for the automatic one-minute refresh.</div>
            @endif
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════════ --}}
    {{-- D. FAKE USERS                                                       --}}
    {{-- ══════════════════════════════════════════════════════════════════ --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4 flex items-center justify-between">
            <div>
                <h3 class="font-semibold text-gray-800">D. Fake Users</h3>
                <p class="text-xs text-gray-400 mt-0.5">
                    One is picked randomly per demo post. Referral links are built from your bot username.
                </p>
            </div>
            <span class="text-xs font-mono bg-purple-100 text-purple-700 px-2.5 py-1 rounded-full font-semibold">
                {{ $fakeUsers->count() }} users
            </span>
        </div>

        {{-- Scrollable user list — 6 rows visible --}}
        @if($fakeUsers->count() > 0)
        <div>
            <div style="max-height:270px; overflow-y:auto;" class="scrollbar-thin">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 uppercase text-xs sticky top-0 z-10">
                        <tr>
                            <th class="px-4 py-2 text-left w-8">#</th>
                            <th class="px-4 py-2 text-left">Grapes ID</th>
                            <th class="px-4 py-2 text-left">Referral Link</th>
                            <th class="px-4 py-2 text-left w-16">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($fakeUsers as $i => $fu)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2 text-gray-400 text-xs">{{ $i + 1 }}</td>
                            <td class="px-4 py-2 font-mono text-gray-800 font-semibold text-xs">{{ $fu->grapes_id }}</td>
                            <td class="px-4 py-2 font-mono text-xs text-gray-500 max-w-xs truncate" title="{{ $fu->referral_link }}">
                                {{ $fu->referral_link }}
                            </td>
                            <td class="px-4 py-2">
                                <form action="{{ route('admin.demo-activity.fake-users.remove', $fu) }}" method="POST">
                                    @csrf
                                    <button type="submit"
                                        data-confirm="Remove fake user {{ $fu->grapes_id }}?"
                                        data-confirm-title="Remove Fake User"
                                        class="text-red-500 hover:text-red-700 text-xs font-semibold">
                                        Remove
                                    </button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Clear all --}}
            <div class="px-6 py-3 bg-gray-50 flex justify-end">
                <form action="{{ route('admin.demo-activity.fake-users.clear-all') }}" method="POST">
                    @csrf
                    <button type="submit"
                        data-confirm="Delete ALL {{ $fakeUsers->count() }} fake users? This cannot be undone."
                        data-confirm-title="Clear All Fake Users"
                        class="text-xs text-red-500 hover:text-red-700 font-semibold">
                        🗑 Clear All ({{ $fakeUsers->count() }})
                    </button>
                </form>
            </div>
        </div>
        @else
        <div class="px-6 py-5 text-sm text-yellow-600 bg-yellow-50">
            ⚠ No fake users yet. Use the forms below to add some.
        </div>
        @endif

        {{-- Bulk generate --}}
        <div class="px-6 py-5">
            <p class="text-sm font-semibold text-gray-700 mb-1">Bulk Generate</p>
            <p class="text-xs text-gray-400 mb-3">
                Auto-generates random Telegram IDs and referral links using your bot username (<code class="bg-gray-100 px-1 rounded">TELEGRAM_BOT_USERNAME</code>).
            </p>
            <form action="{{ route('admin.demo-activity.fake-users.generate-bulk') }}" method="POST" class="flex items-end gap-3">
                @csrf
                @error('count')
                    <p class="text-red-500 text-xs mb-1">{{ $message }}</p>
                @enderror
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">How many to generate?</label>
                    <input type="number" name="count" min="1" max="500" value="500"
                        class="border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none w-32 font-mono">
                </div>
                <button type="submit"
                    data-confirm="Generate up to 500 random fake users?"
                    data-confirm-title="Bulk Generate Fake Users"
                    class="flex items-center gap-2 bg-purple-700 hover:bg-purple-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    ⚡ Generate
                </button>
            </form>
        </div>

        {{-- Add single fake user --}}
        <div class="px-6 py-5">
            <p class="text-sm font-medium text-gray-700 mb-3">Add Single Fake User</p>
            <form action="{{ route('admin.demo-activity.fake-users.add') }}" method="POST" class="space-y-3">
                @csrf
                @error('grapes_id')    <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                @error('referral_link') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Grapes ID (Telegram ID)</label>
                        <input type="text" name="grapes_id" maxlength="50"
                            value="{{ old('grapes_id') }}"
                            placeholder="e.g. 7079282692"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Referral Link</label>
                        <input type="text" name="referral_link" maxlength="300"
                            value="{{ old('referral_link') }}"
                            placeholder="https://t.me/GrapesFinanceBot?start=XXXXXX"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono">
                    </div>
                </div>
                <button type="submit"
                    class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2 rounded-lg text-sm font-semibold transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    Add Fake User
                </button>
            </form>
        </div>
    </div>

    {{-- ── E. Manual Test Buttons ───────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">E. Manual Test</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Sends immediately to the configured channel. Logged as <code class="bg-gray-100 px-1 rounded">manual</code> — does not count against daily auto limits.
                Channel is set in <a href="{{ route('admin.settings.index') }}" class="text-purple-600 hover:underline">Bot Settings</a>.
            </p>
        </div>
        <div class="px-6 py-5 flex flex-wrap gap-4">
            <form action="{{ route('admin.demo-activity.send-deposit') }}" method="POST">
                @csrf
                <button type="submit"
                    data-confirm="Send a DEMO FAKE DEPOSIT message now?"
                    data-confirm-title="Send Demo Deposit"
                    class="flex items-center gap-2 bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    🍇 Send Demo Deposit
                </button>
            </form>
            <form action="{{ route('admin.demo-activity.send-withdrawal') }}" method="POST">
                @csrf
                <button type="submit"
                    data-confirm="Send a DEMO FAKE WITHDRAWAL message now?"
                    data-confirm-title="Send Demo Withdrawal"
                    class="flex items-center gap-2 bg-teal-600 hover:bg-teal-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    ✅ Send Demo Withdrawal
                </button>
            </form>
            <form action="{{ route('admin.demo-activity.send-reinvest') }}" method="POST">
                @csrf
                <button type="submit"
                    data-confirm="Send a DEMO FAKE REINVEST message now?"
                    data-confirm-title="Send Demo Reinvest"
                    class="flex items-center gap-2 bg-purple-600 hover:bg-purple-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    🍷 Send Demo Reinvest
                </button>
            </form>
        </div>
    </div>

    {{-- ── F. Activity Log ──────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h3 class="font-semibold text-gray-800">F. Recent Demo Activity Log</h3>
                <p class="text-xs text-gray-400 mt-0.5">Last 20 demo posts.</p>
            </div>
            <span class="text-xs text-gray-400 bg-gray-100 px-2 py-1 rounded font-mono">{{ $logs->count() }} records</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                    <tr>
                        <th class="px-4 py-2 text-left">Time</th>
                        <th class="px-4 py-2 text-left">Type</th>
                        <th class="px-4 py-2 text-left">Grapes ID</th>
                        <th class="px-4 py-2 text-right">Amount</th>
                        <th class="px-4 py-2 text-right">USD</th>
                        <th class="px-4 py-2 text-left">Duration</th>
                        <th class="px-4 py-2 text-left">By</th>
                        <th class="px-4 py-2 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($logs as $log)
                    @php
                        $statusColor = $log->status === 'sent' ? 'green' : 'red';
                        $typeColor   = match($log->type) { 'deposit' => 'purple', 'reinvest' => 'indigo', default => 'teal' };
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-gray-400 whitespace-nowrap">{{ $log->created_at->format('m-d H:i') }}</td>
                        <td class="px-4 py-2">
                            <span class="px-1.5 py-0.5 rounded bg-{{ $typeColor }}-100 text-{{ $typeColor }}-700 font-medium capitalize">
                                {{ $log->type }}
                            </span>
                        </td>
                        <td class="px-4 py-2 font-mono text-gray-600">{{ $log->fake_grapes_id ?? '—' }}</td>
                        <td class="px-4 py-2 text-right font-mono font-semibold">{{ number_format((float)$log->amount, 2) }} {{ $log->currency }}</td>
                        <td class="px-4 py-2 text-right font-mono text-gray-500">${{ number_format((float)$log->usd_amount, 2) }}</td>
                        <td class="px-4 py-2 text-gray-400">{{ $log->duration_text ?? '—' }}</td>
                        <td class="px-4 py-2">
                            <span class="px-1.5 py-0.5 rounded {{ $log->sent_by === 'manual' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600' }} capitalize">
                                {{ $log->sent_by }}
                            </span>
                        </td>
                        <td class="px-4 py-2">
                            @if($log->status === 'sent')
                                <span class="text-green-600 font-medium">✓ Sent</span>
                            @else
                                <span class="text-red-500" title="{{ $log->error_message }}">✗ Failed</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-6 text-center text-gray-400">No demo activity logged yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
