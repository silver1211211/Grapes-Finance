@extends('admin.layouts.app')
@section('title', 'Bot Settings')
@section('page-title', 'Bot Settings')

@section('content')
<div class="max-w-2xl space-y-6">
    @php
        $debugWebhook = session('webhook_info', $webhookInfo ?? []);
    @endphp

    <div class="flex justify-end">
        <button type="button" onclick="document.getElementById('new-version-modal').classList.remove('hidden')"
            class="bg-purple-700 hover:bg-purple-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold shadow transition">
            New Version
        </button>
    </div>
    @error('new_version')
        <div class="bg-red-50 border border-red-300 text-red-700 px-5 py-3 rounded-lg text-sm">{{ $message }}</div>
    @enderror

    <div id="new-version-modal" class="hidden fixed inset-0 z-50 bg-black/50 p-4 overflow-y-auto">
        <div class="mx-auto bg-white rounded-xl shadow-2xl" style="width: min(100%, 520px); margin-top: 6vh;">
            <div class="px-6 py-4 border-b flex items-center justify-between">
                <div><h3 class="font-semibold text-gray-800">New Version</h3><p class="text-xs text-gray-400">Current bot: <a class="text-purple-700" target="_blank" rel="noopener" href="https://t.me/{{ $currentBotVersion->bot_username }}">{{ '@'.$currentBotVersion->bot_username }}</a></p></div>
                <button type="button" class="text-2xl text-gray-400" onclick="document.getElementById('new-version-modal').classList.add('hidden')">&times;</button>
            </div>
            <form id="new-version-form" method="POST" action="{{ route('admin.settings.new-version.activate') }}" class="px-6 py-5 space-y-4">
                @csrf
                <div><label class="block text-sm font-medium text-gray-700 mb-1">New bot token</label><input id="new-version-token" name="bot_token" type="password" autocomplete="off" required class="w-full border rounded-lg px-3 py-2.5 text-sm"></div>
                <button id="inspect-version-button" type="button" class="w-full border border-purple-700 text-purple-700 rounded-lg py-2 text-sm font-semibold">Fetch Bot Username</button>
                <div id="new-version-identity" class="hidden bg-green-50 text-green-700 rounded-lg px-4 py-3 text-sm"></div>
                <input id="new-version-username" type="hidden" name="bot_username">
                <div id="new-version-confirm" class="hidden space-y-3 border-t pt-4">
                    <label class="flex gap-2 text-sm text-gray-700"><input type="checkbox" name="confirmed_irreversible" value="1" required> I understand this activation cannot be undone from this form.</label>
                    <div><label class="block text-sm font-medium text-gray-700 mb-1">Admin password</label><input name="admin_password" type="password" autocomplete="current-password" required class="w-full border rounded-lg px-3 py-2.5 text-sm"></div>
                    <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white rounded-lg py-2.5 text-sm font-semibold" onclick="return confirm('Activate this new bot version now? Existing users and balances will be snapshotted.')">Confirm &amp; Activate</button>
                </div>
            </form>
            <div class="px-6 pb-6"><h4 class="text-sm font-semibold text-gray-700 mb-2">Version history</h4><div class="max-h-48 overflow-y-auto space-y-2">
                @foreach($botVersionHistory as $version)
                    <div class="bg-gray-50 rounded-lg px-3 py-2 flex justify-between gap-3"><div><div class="text-xs font-semibold {{ $version->is_current ? 'text-green-600' : 'text-gray-500' }}">{{ $version->is_current ? 'Current Version' : 'Old Version' }} · v{{ $version->version_number }}</div><a target="_blank" rel="noopener" class="text-sm text-purple-700" href="https://t.me/{{ $version->bot_username }}">{{ '@'.$version->bot_username }}</a></div><div class="text-[11px] text-gray-400 text-right">{{ $version->activated_at?->format('Y-m-d H:i') }}<br>{{ $version->deactivated_at ? 'Ended '.$version->deactivated_at->format('Y-m-d H:i') : 'Active' }}</div></div>
                @endforeach
            </div></div>
        </div>
    </div>

    {{-- Admin Privacy --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4 flex items-start justify-between gap-4">
            <div>
                <h3 class="font-semibold text-gray-800">Admin Privacy</h3>
                <p class="text-xs text-gray-400 mt-0.5">
                    Restrict the admin panel to trusted browser devices. Bot users and webhooks remain available.
                </p>
            </div>
            <span class="shrink-0 px-2.5 py-1 rounded-full text-xs font-semibold {{ $adminPrivacy['enabled'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                {{ $adminPrivacy['enabled'] ? 'Private Mode On' : 'Private Mode Off' }}
            </span>
        </div>

        @if(session('success_privacy'))
            <div class="px-6 py-3 bg-green-50 text-green-700 text-sm">{{ session('success_privacy') }}</div>
        @endif
        @error('admin_private_mode')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">{{ $message }}</div>
        @enderror
        @error('admin_private_device')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">{{ $message }}</div>
        @enderror

        <div class="px-6 py-5 space-y-4">
            <div class="flex items-center justify-between gap-4 rounded-lg border border-gray-200 p-4">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">This browser device</p>
                    <p class="font-mono text-sm text-gray-800 break-all">{{ $adminPrivacy['current_ip'] }}</p>
                </div>
                @if($adminPrivacy['current_device'])
                    <span class="shrink-0 text-xs font-semibold text-green-600">Trusted</span>
                @else
                    <form action="{{ route('admin.settings.admin-privacy.device.add') }}" method="POST">
                        @csrf
                        <button type="submit" class="shrink-0 bg-purple-700 hover:bg-purple-800 text-white px-4 py-2 rounded-lg text-sm font-semibold transition">
                            Add This Device
                        </button>
                    </form>
                @endif
            </div>

            <div>
                <p class="text-sm font-medium text-gray-700 mb-2">Trusted devices</p>
                <div class="space-y-2">
                    @forelse($adminPrivacy['trusted_devices'] as $device)
                        <div class="flex items-center justify-between gap-3 rounded-lg bg-gray-50 px-3 py-2">
                            <div class="min-w-0">
                                <div class="font-mono text-sm text-gray-700 break-all">{{ $device->ip_address }}</div>
                                <div class="text-[11px] text-gray-400">Last used {{ $device->last_seen_at?->diffForHumans() ?? 'never' }}</div>
                            </div>
                            <form action="{{ route('admin.settings.admin-privacy.device.remove', $device) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-red-600 hover:text-red-700">Remove</button>
                            </form>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">No trusted devices have been added.</p>
                    @endforelse
                </div>
            </div>

            <form action="{{ route('admin.settings.admin-privacy.mode') }}" method="POST">
                @csrf
                <input type="hidden" name="admin_private_mode" value="{{ $adminPrivacy['enabled'] ? 'inactive' : 'active' }}">
                <button type="submit" class="w-full px-5 py-2.5 rounded-lg text-sm font-semibold transition {{ $adminPrivacy['enabled'] ? 'bg-gray-700 hover:bg-gray-800 text-white' : 'bg-purple-700 hover:bg-purple-800 text-white' }}">
                    {{ $adminPrivacy['enabled'] ? 'Turn Off Private Mode' : 'Turn On Private Mode' }}
                </button>
            </form>
        </div>
    </div>

    {{-- Global success banner --}}
    @if(session('success'))
        <div class="bg-green-50 border border-green-300 text-green-800 px-5 py-3 rounded-lg text-sm flex items-start gap-2">
            <span class="mt-0.5">✅</span>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- ── Webhook URL ─────────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Webhook Actions</h3>
        </div>

        @error('webhook')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div>
        @enderror

        <div id="webhook_debug" class="px-6 py-4 space-y-2 text-sm">
            <div class="flex items-center gap-2">
                <span class="text-gray-500 w-44">Telegram Status</span>
                <span id="debug_webhook_status" class="font-semibold text-gray-700">{{ $debugWebhook['status'] ?? 'Unknown' }}</span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-gray-500 w-44">Pending Updates</span>
                <span id="debug_pending_updates" class="font-semibold {{ ($debugWebhook['pending_update_count'] ?? 0) > 0 ? 'text-yellow-600' : 'text-gray-700' }}">{{ $debugWebhook['pending_update_count'] ?? 0 }}</span>
            </div>
            <div class="flex items-start gap-2">
                <span class="text-gray-500 w-44 shrink-0">Last Error</span>
                <span id="debug_last_error" class="{{ ($debugWebhook['last_error_message'] ?? null) ? 'text-red-600' : 'text-green-600' }}">{{ $debugWebhook['last_error_message'] ?? 'None' }}</span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-gray-500 w-44">Last Error Date</span>
                <span id="debug_last_error_date" class="text-gray-500 text-xs">{{ $debugWebhook['last_error_date'] ?? 'None' }}</span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-gray-500 w-44">Bot Token</span>
                <span class="{{ $tokenIsSet ? 'text-green-600' : 'text-red-600' }}">{{ $tokenIsSet ? 'Set' : 'Missing' }}</span>
            </div>
        </div>

        <form id="set_webhook_form" action="{{ route('admin.settings.set-webhook') }}" method="POST" class="px-6 py-5 space-y-4">
            @csrf

            <div id="webhook_save_message" class="hidden px-4 py-3 rounded-lg text-sm"></div>

            <div class="flex items-center gap-3 flex-wrap">
                <button id="set_webhook_button" type="submit" class="flex items-center gap-2 bg-purple-700 hover:bg-purple-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition disabled:opacity-60 disabled:cursor-not-allowed">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    <span>Set Webhook</span>
                </button>
                <a href="{{ route('admin.settings.register-webhook') }}" class="flex items-center gap-2 bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Register Webhook</span>
                </a>
            </div>
        </form>
    </div>

    {{-- ── Check Webhook Info ──────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Check Webhook Status</h3>
            <p class="text-xs text-gray-400 mt-0.5">Fetch live webhook info from Telegram to verify registration.</p>
        </div>

        @error('webhook_info')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div>
        @enderror

        @if(session('webhook_info'))
            @php $wi = session('webhook_info'); @endphp
            <div class="px-6 py-4 space-y-2 text-sm">
                <div class="flex items-start gap-2">
                    <span class="text-gray-500 w-44 shrink-0">Registered URL</span>
                    <span class="font-mono text-xs break-all {{ $wi['url'] === '(none)' ? 'text-gray-400 italic' : 'text-gray-800' }}">{{ $wi['url'] }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-gray-500 w-44">Pending Updates</span>
                    <span class="font-semibold {{ $wi['pending_update_count'] > 0 ? 'text-yellow-600' : 'text-gray-700' }}">
                        {{ $wi['pending_update_count'] }}
                    </span>
                </div>
                @if($wi['max_connections'])
                <div class="flex items-center gap-2">
                    <span class="text-gray-500 w-44">Max Connections</span>
                    <span>{{ $wi['max_connections'] }}</span>
                </div>
                @endif
                @if($wi['last_error_message'])
                <div class="flex items-start gap-2">
                    <span class="text-gray-500 w-44 shrink-0">Last Error</span>
                    <span class="text-red-600">{{ $wi['last_error_message'] }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-gray-500 w-44">Error Date</span>
                    <span class="text-gray-500 text-xs">{{ $wi['last_error_date'] }}</span>
                </div>
                @else
                <div class="flex items-center gap-2">
                    <span class="text-gray-500 w-44">Last Error</span>
                    <span class="text-green-600 text-xs">None ✓</span>
                </div>
                @endif
            </div>
        @endif

        <div class="px-6 py-4 space-y-3">
            <form id="check_webhook_form" action="{{ route('admin.settings.check-webhook') }}" method="POST">
                @csrf
                <button type="submit" class="flex items-center gap-2 bg-gray-700 hover:bg-gray-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Check Webhook</span>
                </button>
            </form>
            <form id="delete_webhook_form" action="{{ route('admin.settings.delete-webhook') }}" method="POST">
                @csrf
                <button type="submit" class="flex items-center gap-2 bg-red-600 hover:bg-red-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    <span>Delete Webhook</span>
                </button>
            </form>
            <div id="check_webhook_message" class="hidden px-4 py-3 rounded-lg text-sm"></div>
        </div>
    </div>

    {{-- ── Admin Timezone ─────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Admin Timezone</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Set your local timezone so all times in the admin panel (demo activity, logs, schedules) match your clock.
                Current: <span class="font-mono text-gray-600">{{ $adminTimezone }}</span>
            </p>
        </div>
        <form action="{{ route('admin.settings.timezone') }}" method="POST" class="px-6 py-5 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Timezone</label>
                <select name="admin_timezone" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    @php
                        $tzGroups = [
                            'Africa'   => ['Africa/Lagos','Africa/Accra','Africa/Nairobi','Africa/Cairo','Africa/Johannesburg','Africa/Abidjan'],
                            'Europe'   => ['Europe/London','Europe/Paris','Europe/Berlin','Europe/Moscow','Europe/Amsterdam'],
                            'America'  => ['America/New_York','America/Chicago','America/Denver','America/Los_Angeles','America/Toronto','America/Sao_Paulo'],
                            'Asia'     => ['Asia/Dubai','Asia/Kolkata','Asia/Singapore','Asia/Tokyo','Asia/Shanghai','Asia/Riyadh'],
                            'Other'    => ['UTC','Pacific/Auckland','Australia/Sydney'],
                        ];
                    @endphp
                    @foreach($tzGroups as $group => $zones)
                        <optgroup label="{{ $group }}">
                            @foreach($zones as $tz)
                                <option value="{{ $tz }}" {{ $adminTimezone === $tz ? 'selected' : '' }}>{{ $tz }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="flex items-center gap-2 bg-purple-700 hover:bg-purple-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                Save Timezone
            </button>
        </form>
    </div>

    {{-- ── Bot Token ────────────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Bot Token</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Stored securely in <code class="bg-gray-100 px-1 rounded">.env</code> and <strong>never displayed</strong>.
                Paste a new token to replace the current one.
                @if($tokenIsSet)
                    <span class="ml-1 text-green-600 font-medium">✓ Token is set</span>
                @else
                    <span class="ml-1 text-red-500 font-medium">⚠ Not configured</span>
                @endif
            </p>
        </div>

        @error('bot_token')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div>
        @enderror

        <form action="{{ route('admin.settings.bot-token') }}" method="POST" class="px-6 py-5 space-y-4">
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">New Bot Token</label>
                <input
                    type="password"
                    name="bot_token"
                    required
                    autocomplete="new-password"
                    placeholder="Paste token from @BotFather — never stored in browser"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono tracking-widest"
                >
                <p class="text-xs text-gray-400 mt-1">
                    Get your token from <a href="https://t.me/BotFather" target="_blank" class="text-purple-600 hover:underline">@BotFather</a>
                    → /mybots → API Token.
                </p>
            </div>

            <button type="submit" class="flex items-center gap-2 bg-gray-800 hover:bg-gray-900 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Reset Bot Token
            </button>
        </form>
    </div>

    {{-- ── Bot Username ─────────────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Bot Username</h3>
            <p class="text-xs text-gray-400 mt-0.5">The bot's Telegram username (without @). Used to build referral links.</p>
        </div>

        @error('bot_username')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div>
        @enderror

        <form action="{{ route('admin.settings.bot-username') }}" method="POST" class="px-6 py-5 space-y-4">
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bot Username</label>
                <div class="flex items-center">
                    <span class="bg-gray-100 border border-r-0 border-gray-300 rounded-l-lg px-3 py-2.5 text-gray-500 text-sm select-none">@</span>
                    <input
                        type="text"
                        name="bot_username"
                        value="{{ old('bot_username', $botUsername) }}"
                        required
                        placeholder="GrapesFinanceBot"
                        pattern="[a-zA-Z0-9_]+"
                        class="flex-1 border border-gray-300 rounded-r-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono"
                    >
                </div>
                <p class="text-xs text-gray-400 mt-1">Letters, numbers and underscores only. No @ needed.</p>
            </div>

            <button type="submit" class="flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Reset Bot Username
            </button>
        </form>
    </div>

    {{-- ── OxaPay Merchant API Key ─────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">OxaPay Merchant API Key</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Used to create White Label payments and verify webhook callbacks.
                The key is <strong>never displayed in full</strong> after saving.
                @if($oxaKeyIsSet)
                    <span class="ml-1 text-green-600 font-medium">✓ Key is set</span>
                @else
                    <span class="ml-1 text-red-500 font-medium">⚠ Not configured — deposits unavailable</span>
                @endif
            </p>
        </div>

        @error('oxapay_merchant_api_key')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div>
        @enderror

        @if($oxaKeyIsSet)
        <div class="px-6 py-3 flex items-center gap-2 text-sm">
            <span class="text-gray-500 w-44 shrink-0">Current Key</span>
            <span class="font-mono text-gray-700 bg-gray-100 px-2 py-0.5 rounded text-xs">{{ $oxaKeyMasked }}</span>
        </div>
        @endif

        <form action="{{ route('admin.settings.oxapay-key') }}" method="POST" class="px-6 py-5 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    {{ $oxaKeyIsSet ? 'Replace API Key' : 'Set API Key' }}
                </label>
                <input
                    type="password"
                    name="oxapay_merchant_api_key"
                    required
                    autocomplete="new-password"
                    placeholder="Paste your OxaPay Merchant API Key"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono tracking-widest"
                >
                <p class="text-xs text-gray-400 mt-1">
                    Get it from your OxaPay merchant dashboard under API settings.
                </p>
            </div>
            <button type="submit" class="flex items-center gap-2 bg-orange-600 hover:bg-orange-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                Save API Key
            </button>
        </form>
    </div>

    {{-- ── OxaPay Callback URL ──────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">OxaPay Callback Status</h3>
            <p class="text-xs text-gray-400 mt-0.5">The callback address is configured securely from the application environment.</p>
        </div>
        <div class="px-6 py-4 text-sm space-y-2">
            <div class="flex items-center gap-2">
                <span class="text-gray-500 w-44 shrink-0">OxaPay API Key</span>
                <span class="{{ $oxaKeyIsSet ? 'text-green-600' : 'text-red-600' }}">{{ $oxaKeyIsSet ? 'Set' : 'Missing' }}</span>
            </div>
            <div class="flex items-start gap-2">
                <span class="text-gray-500 w-44 shrink-0">Latest Failed Error</span>
                <span class="text-xs {{ $latestFailedDepositError ? 'text-red-600' : 'text-gray-400' }}">{{ $latestFailedDepositError ?: 'None' }}</span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-gray-500 w-44 shrink-0">Latest OxaPay Status</span>
                <span class="text-xs text-gray-700">{{ $latestOxaPayResponseStatus ?? 'None' }}</span>
            </div>
            <p class="text-xs text-gray-400">
                OxaPay will POST payment updates to the configured callback endpoint.
            </p>
        </div>
    </div>

    {{-- ── Deposit Currencies (OxaPay) ─────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Deposit Currencies</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Active coins fetched from OxaPay and cached for 6 hours. Only preferred coins supported by OxaPay appear in the deposit menu.
                The cache is also refreshed automatically every 6 hours by the scheduler.
            </p>
        </div>

        @error('currencies')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div>
        @enderror

        <div class="px-6 py-4 space-y-3 text-sm">
            @if($currencyCache['cached'])
                @php
                    $preferred = ['TRX','BTC','DOGE','LTC','DASH','BCH','XRP','BNB','TON','RVN','ZEC','USDT','ETH','POL','SHIB','SOL','XMR'];
                    $visible   = array_values(array_filter($preferred, fn($c) => in_array($c, $currencyCache['symbols'])));
                    $hidden    = array_values(array_diff($preferred, $visible));
                @endphp

                <div class="flex items-start gap-2">
                    <span class="text-gray-500 w-44 shrink-0">Status</span>
                    <span class="text-green-600 font-medium">Cached · {{ count($currencyCache['symbols']) }} active coins from OxaPay</span>
                </div>

                @if(!empty($visible))
                <div class="flex items-start gap-2">
                    <span class="text-gray-500 w-44 shrink-0">Deposit Menu Shows</span>
                    <div class="flex flex-wrap gap-1">
                        @foreach($visible as $coin)
                            <span class="bg-green-100 text-green-800 text-xs font-medium px-2 py-0.5 rounded">{{ $coin }}</span>
                        @endforeach
                    </div>
                </div>
                @endif

                @if(!empty($hidden))
                <div class="flex items-start gap-2">
                    <span class="text-gray-500 w-44 shrink-0">Hidden (unsupported)</span>
                    <div class="flex flex-wrap gap-1">
                        @foreach($hidden as $coin)
                            <span class="bg-gray-100 text-gray-500 text-xs font-medium px-2 py-0.5 rounded line-through">{{ $coin }}</span>
                        @endforeach
                    </div>
                </div>
                @endif
            @else
                <div class="flex items-center gap-2">
                    <span class="text-gray-500 w-44">Status</span>
                    <span class="text-yellow-600 font-medium">Not cached — click Sync Now to load</span>
                </div>
            @endif
        </div>

        <div class="px-6 py-4">
            <form action="{{ route('admin.settings.sync-currencies') }}" method="POST">
                @csrf
                <button type="submit" class="flex items-center gap-2 bg-teal-600 hover:bg-teal-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    Sync Now
                </button>
            </form>
        </div>
    </div>

    {{-- ── Channel Notifications ──────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Channel Notifications</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Send formatted announcements to a public Telegram channel when deposits, reinvestments, or withdrawals occur.
                The bot must be an <strong>admin</strong> in the channel to post.
            </p>
        </div>

        @error('notification')
            <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div>
        @enderror

        <form action="{{ route('admin.settings.notification.update') }}" method="POST" class="px-6 py-5 space-y-5">
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Channel Username</label>
                <div class="flex items-center">
                    <span class="bg-gray-100 border border-r-0 border-gray-300 rounded-l-lg px-3 py-2.5 text-gray-500 text-sm select-none">@</span>
                    <input
                        type="text"
                        name="notification_channel_username"
                        value="{{ old('notification_channel_username', ltrim($ntf['channel_username'], '@')) }}"
                        placeholder="GrapesFinanceChannel"
                        class="flex-1 border border-gray-300 rounded-r-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono"
                    >
                </div>
                <p class="text-xs text-gray-400 mt-1">Enter the channel username without @. Leave blank to disable all channel notifications.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Deposit Notifications</label>
                    <select name="deposit_notifications_enabled"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="yes" {{ $ntf['deposit_enabled'] === 'yes' ? 'selected' : '' }}>Enabled</option>
                        <option value="no"  {{ $ntf['deposit_enabled'] === 'no'  ? 'selected' : '' }}>Disabled</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Reinvest Notifications</label>
                    <select name="reinvest_notifications_enabled"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="yes" {{ $ntf['reinvest_enabled'] === 'yes' ? 'selected' : '' }}>Enabled</option>
                        <option value="no"  {{ $ntf['reinvest_enabled'] === 'no'  ? 'selected' : '' }}>Disabled</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawal Notifications</label>
                    <select name="withdrawal_notifications_enabled"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="yes" {{ $ntf['withdrawal_enabled'] === 'yes' ? 'selected' : '' }}>Enabled</option>
                        <option value="no"  {{ $ntf['withdrawal_enabled'] === 'no'  ? 'selected' : '' }}>Disabled</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center gap-3 flex-wrap">
                <button type="submit"
                    class="flex items-center gap-2 bg-purple-700 hover:bg-purple-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    Save Notification Settings
                </button>
            </div>
        </form>

        <div class="px-6 py-4">
            <form action="{{ route('admin.settings.notification.test') }}" method="POST">
                @csrf
                <button type="submit"
                    class="flex items-center gap-2 bg-green-600 hover:bg-green-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition"
                    onclick="return confirm('Send a test message to the configured channel?')">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                    </svg>
                    Send Test Notification
                </button>
            </form>
            <p class="text-xs text-gray-400 mt-2">Sends a test message to verify the bot can post to the channel.</p>
        </div>
    </div>

    {{-- ── Support Chat Settings ──────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Support Chat Settings</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Configure the support admin and helpdesk working hours.
            </p>
        </div>
        @if(session('success_support'))
            <div class="px-6 py-3 bg-green-50 text-green-700 text-sm">✅ {{ session('success_support') }}</div>
        @endif
        <form action="{{ route('admin.settings.support-admin') }}" method="POST" class="px-6 py-5 space-y-5">
            @csrf

            {{-- Admin Telegram ID --}}
            <div class="max-w-sm">
                <label class="block text-sm font-medium text-gray-700 mb-1">Support Admin Telegram ID</label>
                <input type="text" name="support_admin_telegram_id"
                       value="{{ old('support_admin_telegram_id', $supportAdminTelegramId) }}"
                       placeholder="e.g. 5951238801"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono">
                <p class="text-xs text-gray-400 mt-1">Receives all user messages. Can reply with <code>/reply {id} message</code>.</p>
            </div>

            {{-- Working Hours --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Working Hours</label>
                <div class="flex items-center gap-3">
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">From</label>
                        <input type="time" name="support_hours_start"
                               value="{{ old('support_hours_start', $supportHoursStart) }}"
                               class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <span class="text-gray-400 mt-4">—</span>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">To</label>
                        <input type="time" name="support_hours_end"
                               value="{{ old('support_hours_end', $supportHoursEnd) }}"
                               class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                </div>
                <p class="text-xs text-gray-400 mt-1">Times are in the server timezone ({{ config('app.timezone') }}).</p>
            </div>

            {{-- Working Days --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Working Days</label>
                <div class="flex flex-wrap gap-3">
                    @php
                        $activeDays = array_map('intval', explode(',', $supportWorkingDays));
                        $dayNames   = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
                    @endphp
                    @foreach($dayNames as $num => $label)
                    <label class="flex items-center gap-1.5 text-sm cursor-pointer">
                        <input type="checkbox" name="support_working_days[]" value="{{ $num }}"
                               {{ in_array($num, $activeDays) ? 'checked' : '' }}
                               class="rounded text-purple-600 focus:ring-purple-500">
                        {{ $label }}
                    </label>
                    @endforeach
                </div>
            </div>

            <button type="submit" class="bg-purple-700 hover:bg-purple-800 text-white px-5 py-2 rounded-lg text-sm font-semibold transition">
                Save Support Settings
            </button>
        </form>
    </div>

    {{-- ── Daily Quest Settings ───────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Daily Quest Settings</h3>
            <p class="text-xs text-gray-400 mt-0.5">Set the TRX reward users earn per completed daily quest.</p>
        </div>
        @if(session('success_quest'))
            <div class="px-6 py-3 bg-green-50 text-green-700 text-sm">✅ {{ session('success_quest') }}</div>
        @endif
        <form action="{{ route('admin.settings.daily-quest') }}" method="POST" class="px-6 py-5">
            @csrf
            <div class="max-w-xs">
                <label class="block text-sm font-medium text-gray-700 mb-1">Reward per Completed Quest (TRX)</label>
                <input type="number" step="0.00000001" name="daily_quest_reward_trx" min="0"
                       value="{{ old('daily_quest_reward_trx', $dailyQuestReward) }}"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-1">Default: 0.25 TRX. Applied to each individual quest claimed.</p>
            </div>
            <button type="submit" class="mt-4 bg-purple-700 hover:bg-purple-800 text-white px-5 py-2 rounded-lg text-sm font-semibold transition">
                Save Quest Settings
            </button>
        </form>
    </div>

    {{-- ── Withdrawal Settings ─────────────────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
        <div class="px-6 py-4">
            <h3 class="font-semibold text-gray-800">Withdrawal Settings</h3>
            <p class="text-xs text-gray-400 mt-0.5">
                Configure withdrawal requirements, limits, fees, and admin approval.
                Status is currently:
                <span class="font-semibold {{ $wdl['enabled'] === 'active' ? 'text-green-600' : 'text-red-600' }}">
                    {{ $wdl['enabled'] === 'active' ? 'Active' : 'Disabled' }}
                </span>
            </p>
        </div>

        @error('withdrawals_enabled') <div class="px-6 py-3 bg-red-50 text-red-700 text-sm">⚠ {{ $message }}</div> @enderror

        <form action="{{ route('admin.settings.withdrawal.update') }}" method="POST" class="px-6 py-5 space-y-5">
            @csrf

            {{-- Status --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawals Status</label>
                <select name="withdrawals_enabled"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <option value="active"   {{ $wdl['enabled'] === 'active'   ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ $wdl['enabled'] === 'inactive' ? 'selected' : '' }}>Inactive (disabled for all users)</option>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Minimum Withdrawal (TRX)</label>
                    <input type="number" step="0.01" min="0" name="minimum_withdrawal_amount"
                        value="{{ old('minimum_withdrawal_amount', $wdl['min_withdrawal']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawal Fee (TRX)</label>
                    <input type="number" step="0.01" min="0" name="withdrawal_fee"
                        value="{{ old('withdrawal_fee', $wdl['fee']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawal Limit Percent (%)</label>
                    <input type="number" step="0.1" min="0" name="withdrawal_limit_percent"
                        value="{{ old('withdrawal_limit_percent', $wdl['limit_percent']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <p class="text-xs text-gray-400 mt-1">Limit = Total Deposits × (1 + %/100). Default 30 means 130% of deposits.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Required Affiliate Count</label>
                    <input type="number" step="1" min="0" name="required_affiliate_count"
                        value="{{ old('required_affiliate_count', $wdl['required_affiliate_count']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Affiliate Boost Required Earnings (TRX)</label>
                    <input type="number" step="0.01" min="0" name="affiliate_boost_required_earnings"
                        value="{{ old('affiliate_boost_required_earnings', $wdl['boost_required']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Affiliate Boost Amount (TRX)</label>
                    <input type="number" step="0.01" min="0" name="affiliate_boost_amount"
                        value="{{ old('affiliate_boost_amount', $wdl['boost_amount']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Required Deposit to Activate Withdrawal (TRX)</label>
                    <input type="number" step="0.01" min="0" name="withdrawal_required_deposit"
                        value="{{ old('withdrawal_required_deposit', $wdl['required_deposit']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <p class="text-xs text-gray-400 mt-1">Minimum all-time deposits a user must have before withdrawals are unlocked.</p>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Withdrawal Admin Telegram ID</label>
                <input type="text" name="withdrawal_admin_telegram_id"
                    value="{{ old('withdrawal_admin_telegram_id', $wdl['admin_telegram_id']) }}"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono">
                <p class="text-xs text-gray-400 mt-1">Only this Telegram ID can approve or reject withdrawal requests via Telegram.</p>
            </div>

            <button type="submit"
                class="flex items-center gap-2 bg-purple-700 hover:bg-purple-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                Save Withdrawal Settings
            </button>
        </form>
    </div>

</div>
<script>
    document.getElementById('inspect-version-button')?.addEventListener('click', async () => {
        const button = document.getElementById('inspect-version-button');
        const token = document.getElementById('new-version-token').value.trim();
        if (!token) return;
        button.disabled = true; button.textContent = 'Checking Telegram…';
        try {
            const response = await fetch(@json(route('admin.settings.new-version.inspect')), {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())}, body:JSON.stringify({bot_token:token})});
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.message || 'Validation failed');
            document.getElementById('new-version-username').value = data.username;
            const identity = document.getElementById('new-version-identity'); identity.textContent = `Telegram bot found: @${data.username}`; identity.classList.remove('hidden');
            document.getElementById('new-version-confirm').classList.remove('hidden');
        } catch (error) { alert(error.message); }
        finally { button.disabled = false; button.textContent = 'Fetch Bot Username'; }
    });
    const setWebhookForm = document.getElementById('set_webhook_form');
    const setWebhookButton = document.getElementById('set_webhook_button');
    const webhookSaveMessage = document.getElementById('webhook_save_message');
    const checkWebhookForm = document.getElementById('check_webhook_form');
    const checkWebhookMessage = document.getElementById('check_webhook_message');
    const deleteWebhookForm = document.getElementById('delete_webhook_form');
    const debugWebhookUrl = document.getElementById('debug_webhook_url');
    const debugWebhookStatus = document.getElementById('debug_webhook_status');
    const debugPendingUpdates = document.getElementById('debug_pending_updates');
    const debugLastError = document.getElementById('debug_last_error');
    const debugLastErrorDate = document.getElementById('debug_last_error_date');

    const showMessage = (el, message, isSuccess) => {
        if (!el) return;
        el.textContent = message;
        el.className = isSuccess
            ? 'px-4 py-3 rounded-lg text-sm bg-green-50 border border-green-300 text-green-800'
            : 'px-4 py-3 rounded-lg text-sm bg-red-50 border border-red-300 text-red-700';
    };

    const showWebhookMessage = (message, isSuccess) => showMessage(webhookSaveMessage, message, isSuccess);

    const updateWebhookDebug = (info = {}) => {
        if (debugWebhookUrl) {
            debugWebhookUrl.textContent = info.url || '(none)';
            debugWebhookUrl.className = (info.url && info.url !== '(none)')
                ? 'font-mono text-xs break-all text-gray-800'
                : 'font-mono text-xs break-all text-gray-400 italic';
        }

        if (debugWebhookStatus) {
            debugWebhookStatus.textContent = info.status || 'Unknown';
        }

        if (debugPendingUpdates) {
            const pending = Number(info.pending_update_count || 0);
            debugPendingUpdates.textContent = pending;
            debugPendingUpdates.className = pending > 0 ? 'font-semibold text-yellow-600' : 'font-semibold text-gray-700';
        }

        if (debugLastError) {
            debugLastError.textContent = info.last_error_message || 'None';
            debugLastError.className = info.last_error_message ? 'text-red-600' : 'text-green-600';
        }

        if (debugLastErrorDate) {
            debugLastErrorDate.textContent = info.last_error_date || 'None';
        }
    };

    const readResponse = async (response) => {
        const text = await response.text();

        try {
            return text ? JSON.parse(text) : {};
        } catch (error) {
            const title = text.match(/<title>(.*?)<\/title>/i)?.[1];
            return {
                ok: false,
                message: title || text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim() || `HTTP ${response.status}`,
            };
        }
    };

    const submitWebhookForm = async (form, button, savingText, messageEl = webhookSaveMessage) => {
        if (!form.reportValidity()) {
            return;
        }

        const buttonLabel = button?.querySelector('span') || button;
        const originalText = buttonLabel?.textContent;

        if (button) {
            button.disabled = true;
        }

        if (buttonLabel) {
            buttonLabel.textContent = savingText;
        }

        if (messageEl) {
            messageEl.className = 'hidden px-4 py-3 rounded-lg text-sm';
        }

        // Always use only the pathname so fetch hits the current server,
        // not whatever domain is baked into the absolute form.action URL
        // (which can point to an expired tunnel if APP_URL was previously overwritten).
        const actionPath = new URL(form.action, window.location.origin).pathname;

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
            || form.querySelector('input[name="_token"]')?.value
            || '';

        try {
            const response = await fetch(actionPath, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: new FormData(form),
            });

            const data = await readResponse(response);
            const validationError = Object.values(data.errors || {})[0]?.[0];
            const message = data.message || validationError || `HTTP ${response.status}`;

            if (data.webhook_info) {
                updateWebhookDebug(data.webhook_info);
            }

            showMessage(messageEl, message, response.ok && data.ok !== false);
        } catch (error) {
            showMessage(
                messageEl,
                `Network error: ${error.message || 'Failed to reach the server. Is Laravel running?'}`,
                false
            );
        } finally {
            if (button) {
                button.disabled = false;
            }

            if (buttonLabel && originalText) {
                buttonLabel.textContent = originalText;
            }
        }
    };

    if (setWebhookForm && setWebhookButton && webhookSaveMessage) {
        setWebhookForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            await submitWebhookForm(setWebhookForm, setWebhookButton, 'Saving...');
        });
    }

    if (checkWebhookForm) {
        checkWebhookForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            await submitWebhookForm(checkWebhookForm, checkWebhookForm.querySelector('button'), 'Checking...', checkWebhookMessage);
        });
    }

    if (deleteWebhookForm) {
        deleteWebhookForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            await submitWebhookForm(deleteWebhookForm, deleteWebhookForm.querySelector('button'), 'Deleting...', checkWebhookMessage);
        });
    }
</script>
@endsection
