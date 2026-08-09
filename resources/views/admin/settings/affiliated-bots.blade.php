@extends('admin.layouts.app')
@section('title', 'Affiliated Bots')
@section('page-title', 'Affiliated Bots')

@section('content')
<div class="max-w-2xl space-y-6">

    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif

    <form action="{{ route('admin.settings.affiliated-bots.update') }}" method="POST" class="bg-white rounded-xl shadow p-6 space-y-6">
        @csrf

        {{-- Header --}}
        <div class="space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Section Title</label>
                <input type="text" name="title" value="{{ $title }}" placeholder="Explore Our Affiliated Bots"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-1">Shown as: ⭐ Your Title ⭐</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Title Link <span class="text-gray-400 font-normal">(optional — hidden URL for the title)</span></label>
                <input type="url" name="title_url" value="{{ $titleUrl }}" placeholder="https://t.me/your_channel"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-1">Leave blank to show title as plain bold text with no link.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                <textarea name="description" rows="2"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">{{ $description }}</textarea>
            </div>
        </div>

        {{-- Bot list --}}
        <div class="border-t pt-5">
            <div class="flex items-center justify-between mb-3">
                <label class="text-sm font-semibold text-gray-700">Bot List</label>
                <button type="button" id="add-bot"
                    class="text-xs bg-purple-600 hover:bg-purple-700 text-white px-3 py-1.5 rounded-lg transition">+ Add Bot</button>
            </div>
            <p class="text-xs text-gray-400 mb-4">Each bot shows as: <code>N) Bot Name</code> then <code>@username</code> as a clickable link.</p>

            <div id="bots-list" class="space-y-3">
                @foreach($bots as $i => $bot)
                <div class="bot-row border border-gray-200 rounded-lg p-4 space-y-3 bg-gray-50">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-gray-500">Bot #{{ $i + 1 }}</span>
                        <button type="button" class="remove-bot text-xs text-red-500 hover:text-red-700">✕ Remove</button>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-600 mb-1">Bot Name <span class="text-red-400">*</span></label>
                        <input type="text" name="bots[{{ $i }}][name]" value="{{ $bot['name'] }}" placeholder="TON Doubler 2x in 12hours"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-gray-600 mb-1">Username <span class="text-red-400">*</span></label>
                            <input type="text" name="bots[{{ $i }}][username]" value="{{ $bot['username'] }}" placeholder="TON_Doubler_12hrs_bot"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                            <p class="text-xs text-gray-400 mt-0.5">Without @</p>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-600 mb-1">Hidden Link <span class="text-gray-400 font-normal">(optional)</span></label>
                            <input type="url" name="bots[{{ $i }}][url]" value="{{ $bot['url'] }}" placeholder="https://t.me/..."
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                            <p class="text-xs text-gray-400 mt-0.5">Overrides t.me link</p>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>

            @if(empty($bots))
            <p id="empty-msg" class="text-sm text-gray-400 italic">No bots added yet. Click "+ Add Bot" to start.</p>
            @else
            <p id="empty-msg" class="text-sm text-gray-400 italic hidden">No bots added yet. Click "+ Add Bot" to start.</p>
            @endif
        </div>

        {{-- Footer --}}
        <div class="border-t pt-5">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Footer Text <span class="text-gray-400 font-normal">(optional)</span></label>
            <textarea name="footer" rows="2" placeholder="-----------☝️----------&#10;🎁 You will receive a bonus of 0.1 TRX here when you join any affiliated bots above."
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">{{ $footer }}</textarea>
            <p class="text-xs text-gray-400 mt-1">Appears at the very bottom of the message, after the bot list. Leave blank to hide.</p>
        </div>

        {{-- See More Buttons --}}
        <div class="border-t pt-5">
            <div class="flex items-center justify-between mb-2">
                <div>
                    <label class="text-sm font-semibold text-gray-700">See More Buttons</label>
                    <p class="text-xs text-gray-400 mt-0.5">Inline buttons shown below the message, e.g. "🔄 See more Investment Bots (124 left)"</p>
                </div>
                <button type="button" id="add-more-btn"
                    class="text-xs bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg transition">+ Add Button</button>
            </div>

            <div id="more-buttons-list" class="space-y-3 mt-3">
                @foreach($moreButtons as $j => $btn)
                <div class="more-btn-row border border-indigo-100 rounded-lg p-4 space-y-3 bg-indigo-50">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-medium text-indigo-500">Button #{{ $j + 1 }}</span>
                        <button type="button" class="remove-more-btn text-xs text-red-500 hover:text-red-700">✕ Remove</button>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-gray-600 mb-1">Label <span class="text-red-400">*</span></label>
                            <input type="text" name="more_buttons[{{ $j }}][label]" value="{{ $btn['label'] }}" placeholder="Investment Bots"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                            <p class="text-xs text-gray-400 mt-0.5">Shows as "See more {label}"</p>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-600 mb-1">Count <span class="text-gray-400 font-normal">(optional)</span></label>
                            <input type="number" name="more_buttons[{{ $j }}][count]" value="{{ $btn['count'] }}" placeholder="124" min="0"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                            <p class="text-xs text-gray-400 mt-0.5">Shows as "(N left)"</p>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-600 mb-1">URL <span class="text-red-400">*</span></label>
                        <input type="url" name="more_buttons[{{ $j }}][url]" value="{{ $btn['url'] }}" placeholder="https://t.me/your_channel"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div>
                </div>
                @endforeach
            </div>

            @if(empty($moreButtons))
            <p id="empty-more-msg" class="text-sm text-gray-400 italic">No buttons added yet.</p>
            @else
            <p id="empty-more-msg" class="text-sm text-gray-400 italic hidden">No buttons added yet.</p>
            @endif
        </div>

        <button type="submit" class="bg-purple-700 hover:bg-purple-800 text-white px-6 py-2.5 rounded-lg text-sm font-medium transition">
            Save Affiliated Bots
        </button>
    </form>
</div>

<script>
let botIndex = {{ count($bots) }};
let moreBtnIndex = {{ count($moreButtons) }};

function makeBotRow(idx) {
    return `<div class="bot-row border border-gray-200 rounded-lg p-4 space-y-3 bg-gray-50">
        <div class="flex items-center justify-between">
            <span class="text-xs font-medium text-gray-500">Bot #${idx + 1}</span>
            <button type="button" class="remove-bot text-xs text-red-500 hover:text-red-700">✕ Remove</button>
        </div>
        <div>
            <label class="block text-xs text-gray-600 mb-1">Bot Name <span class="text-red-400">*</span></label>
            <input type="text" name="bots[${idx}][name]" placeholder="TON Doubler 2x in 12hours"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs text-gray-600 mb-1">Username <span class="text-red-400">*</span></label>
                <input type="text" name="bots[${idx}][username]" placeholder="TON_Doubler_12hrs_bot"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-0.5">Without @</p>
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Hidden Link <span class="text-gray-400 font-normal">(optional)</span></label>
                <input type="url" name="bots[${idx}][url]" placeholder="https://t.me/..."
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-0.5">Overrides t.me link</p>
            </div>
        </div>
    </div>`;
}

function makeMoreBtnRow(idx) {
    return `<div class="more-btn-row border border-indigo-100 rounded-lg p-4 space-y-3 bg-indigo-50">
        <div class="flex items-center justify-between">
            <span class="text-xs font-medium text-indigo-500">Button #${idx + 1}</span>
            <button type="button" class="remove-more-btn text-xs text-red-500 hover:text-red-700">✕ Remove</button>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs text-gray-600 mb-1">Label <span class="text-red-400">*</span></label>
                <input type="text" name="more_buttons[${idx}][label]" placeholder="Investment Bots"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                <p class="text-xs text-gray-400 mt-0.5">Shows as "See more {label}"</p>
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Count <span class="text-gray-400 font-normal">(optional)</span></label>
                <input type="number" name="more_buttons[${idx}][count]" placeholder="124" min="0"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
                <p class="text-xs text-gray-400 mt-0.5">Shows as "(N left)"</p>
            </div>
        </div>
        <div>
            <label class="block text-xs text-gray-600 mb-1">URL <span class="text-red-400">*</span></label>
            <input type="url" name="more_buttons[${idx}][url]" placeholder="https://t.me/your_channel"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>
    </div>`;
}

document.getElementById('add-bot').addEventListener('click', () => {
    const list = document.getElementById('bots-list');
    list.insertAdjacentHTML('beforeend', makeBotRow(botIndex++));
    document.getElementById('empty-msg').classList.add('hidden');
    bindRemoveBot(list.lastElementChild);
});

document.getElementById('add-more-btn').addEventListener('click', () => {
    const list = document.getElementById('more-buttons-list');
    list.insertAdjacentHTML('beforeend', makeMoreBtnRow(moreBtnIndex++));
    document.getElementById('empty-more-msg').classList.add('hidden');
    bindRemoveMoreBtn(list.lastElementChild);
});

function bindRemoveBot(row) {
    row.querySelector('.remove-bot').addEventListener('click', () => {
        row.remove();
        if (!document.querySelector('.bot-row')) {
            document.getElementById('empty-msg').classList.remove('hidden');
        }
        document.querySelectorAll('.bot-row').forEach((r, i) => {
            r.querySelector('span').textContent = `Bot #${i + 1}`;
        });
    });
}

function bindRemoveMoreBtn(row) {
    row.querySelector('.remove-more-btn').addEventListener('click', () => {
        row.remove();
        if (!document.querySelector('.more-btn-row')) {
            document.getElementById('empty-more-msg').classList.remove('hidden');
        }
        document.querySelectorAll('.more-btn-row').forEach((r, i) => {
            r.querySelector('span').textContent = `Button #${i + 1}`;
        });
    });
}

document.querySelectorAll('.bot-row').forEach(bindRemoveBot);
document.querySelectorAll('.more-btn-row').forEach(bindRemoveMoreBtn);
</script>
@endsection
