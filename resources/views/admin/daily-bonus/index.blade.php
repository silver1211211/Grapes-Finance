@extends('admin.layouts.app')
@section('title', 'Daily Bonus Settings')
@section('page-title', 'Daily Bonus Settings')

@section('content')
<div class="max-w-2xl space-y-6">

    @if(session('success'))
        <div class="bg-green-50 border border-green-300 text-green-800 px-5 py-3 rounded-lg text-sm flex items-start gap-2">
            <span class="mt-0.5">✅</span><span>{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-sm space-y-1">
            @foreach($errors->all() as $e)<div>• {{ $e }}</div>@endforeach
        </div>
    @endif

    {{-- ── Info card ─────────────────────────────────────────────────────── --}}
    <div class="bg-blue-50 border border-blue-200 rounded-xl px-5 py-4 text-sm text-blue-800 space-y-1">
        <p class="font-semibold">How Daily Bonus works</p>
        <p>When a user taps <strong>🍎 Daily Rewards</strong>, they instantly receive a random TRX amount between your min and max values. After claiming, a cooldown timer runs before they can claim again.</p>
        <p class="mt-1">The sponsored block and referral line appear in <em>every</em> response — both on a successful claim and during cooldown.</p>
    </div>

    {{-- ── Settings form ─────────────────────────────────────────────────── --}}
    <form action="{{ route('admin.daily-bonus.update') }}" method="POST" class="space-y-5">
        @csrf

        {{-- A. Toggle + Cooldown ─────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
            <div class="px-6 py-4">
                <h3 class="font-semibold text-gray-800">A. Status & Cooldown</h3>
            </div>
            <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Daily Bonus</label>
                    <select name="daily_bonus_enabled"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                        <option value="active"   {{ $cfg['enabled'] === 'active'   ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $cfg['enabled'] === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Cooldown (hours)</label>
                    <input type="number" name="daily_bonus_cooldown_hours" min="1" max="168"
                        value="{{ old('daily_bonus_cooldown_hours', $cfg['cooldown_hours']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <p class="text-xs text-gray-400 mt-1">How many hours before a user can claim again (default: 24).</p>
                </div>
            </div>
        </div>

        {{-- B. Bonus Amount Range ─────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
            <div class="px-6 py-4">
                <h3 class="font-semibold text-gray-800">B. Bonus Amount Range (TRX)</h3>
                <p class="text-xs text-gray-400 mt-0.5">Each claim distributes a random amount within this range.</p>
            </div>
            <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Min TRX</label>
                    <input type="number" name="daily_bonus_min_trx" step="0.00000001" min="0.00000001"
                        value="{{ old('daily_bonus_min_trx', $cfg['min_trx']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Max TRX</label>
                    <input type="number" name="daily_bonus_max_trx" step="0.00000001" min="0.00000001"
                        value="{{ old('daily_bonus_max_trx', $cfg['max_trx']) }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none font-mono">
                </div>
            </div>
            <div class="px-6 py-3 bg-gray-50 text-xs text-gray-500">
                Example: min <span class="font-mono">0.0001</span> — max <span class="font-mono">0.3</span>
                → user receives something like <span class="font-mono">0.00697170 TRX</span>
            </div>
        </div>

        {{-- C. Sponsor Block ─────────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
            <div class="px-6 py-4">
                <h3 class="font-semibold text-gray-800">C. Sponsor Block</h3>
                <p class="text-xs text-gray-400 mt-0.5">
                    Shown as a Telegram quote block in every daily bonus response.
                    Leave blank to hide the block.
                </p>
            </div>
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Sponsor Text</label>
                    <input type="text" name="daily_bonus_sponsor_name"
                        value="{{ old('daily_bonus_sponsor_name', $cfg['sponsor_name']) }}"
                        placeholder="e.g. SUNDOG Community Airdrop 🚀 @SUNDOG_airdrop2025bot"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <p class="text-xs text-gray-400 mt-1">
                        This text appears inside a <code class="bg-gray-100 px-1 rounded">&lt;blockquote&gt;</code> (the bordered quote block in Telegram).
                        Include the bot username and any emoji you want.
                    </p>
                </div>

                {{-- Live preview ─────────────────────────────────────────── --}}
                <div>
                    <p class="text-xs font-medium text-gray-500 mb-1">Preview (approximate)</p>
                    <div class="bg-gray-900 rounded-xl p-4 text-sm text-white space-y-2 font-sans" style="max-width:380px">
                        <p>✅ You have earned <strong>0.00697170 TRX</strong> from the bonus.</p>
                        <p class="text-gray-400 tracking-widest text-xs">~~~~~~~~~~</p>
                        <div id="preview_sponsor_block"
                             class="border-l-4 border-blue-400 pl-3 py-1 text-gray-200 text-xs bg-gray-800 rounded-r"
                             style="{{ $cfg['sponsor_name'] ? '' : 'display:none' }}">
                            <span id="preview_sponsor_text">{{ $cfg['sponsor_name'] }}</span>
                        </div>
                        <p><span class="text-yellow-400">🤞</span> <u>VISIT OUR SPONSORS TO KEEP US GOING!</u> <span class="text-yellow-400">🤞</span></p>
                        <p class="text-gray-300 text-xs">‼️ Share your link <span class="text-blue-400">https://t.me/YourBot?start=CODE</span> <em>and receive <span id="preview_reward">{{ $cfg['referral_reward_text'] }}</span>.</em></p>
                    </div>
                </div>
            </div>
        </div>

        {{-- D. Referral Line ─────────────────────────────────────────────── --}}
        <div class="bg-white rounded-xl shadow divide-y divide-gray-100">
            <div class="px-6 py-4">
                <h3 class="font-semibold text-gray-800">D. Referral Line</h3>
                <p class="text-xs text-gray-400 mt-0.5">
                    Text after the user's referral link. The link itself is auto-filled with the user's unique referral code.
                </p>
            </div>
            <div class="px-6 py-5">
                <label class="block text-sm font-medium text-gray-700 mb-1">Reward Text</label>
                <div class="flex items-center gap-2">
                    <span class="text-sm text-gray-500 whitespace-nowrap">‼️ Share your link [user link] <em>and receive</em></span>
                    <input type="text" name="daily_bonus_referral_reward_text" maxlength="50"
                        value="{{ old('daily_bonus_referral_reward_text', $cfg['referral_reward_text']) }}"
                        placeholder="0.1TRX"
                        class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none w-28 font-mono">
                    <span class="text-sm text-gray-500">.</span>
                </div>
                <p class="text-xs text-gray-400 mt-2">Example: <code class="bg-gray-100 px-1 rounded">0.1TRX</code></p>
            </div>
        </div>

        {{-- Save ─────────────────────────────────────────────────────────── --}}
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

</div>

<script>
// Live preview update
const sponsorInput  = document.querySelector('[name="daily_bonus_sponsor_name"]');
const rewardInput   = document.querySelector('[name="daily_bonus_referral_reward_text"]');
const previewBlock  = document.getElementById('preview_sponsor_block');
const previewText   = document.getElementById('preview_sponsor_text');
const previewReward = document.getElementById('preview_reward');

function updatePreview() {
    const val = sponsorInput.value.trim();
    if (val) {
        previewBlock.style.display = '';
        previewText.textContent = val;
    } else {
        previewBlock.style.display = 'none';
    }
    previewReward.textContent = rewardInput.value.trim() || '0.1TRX';
}
sponsorInput.addEventListener('input', updatePreview);
rewardInput.addEventListener('input', updatePreview);
</script>
@endsection
