@extends('admin.layouts.app')
@section('title', 'Support Chat')
@section('page-title', 'Support Chat')

@section('content')

{{-- User info card --}}
<div class="bg-white rounded-xl shadow p-5 mb-5 flex flex-wrap items-center gap-4">
    <div class="w-12 h-12 rounded-full bg-purple-100 flex items-center justify-center flex-shrink-0">
        <span class="text-purple-700 font-bold text-lg">
            {{ strtoupper(substr($conversation->first_name ?? $conversation->telegram_id, 0, 1)) }}
        </span>
    </div>
    <div class="flex-1">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-semibold text-gray-800 text-lg">
                {{ $conversation->first_name ?? 'Unknown' }}
                @if($conversation->last_name) {{ $conversation->last_name }} @endif
            </span>
            @if($conversation->username)
                <span class="text-gray-500 text-sm">{{ '@'.$conversation->username }}</span>
            @endif
            <span class="font-mono text-xs bg-gray-100 px-2 py-0.5 rounded text-gray-600">
                {{ $conversation->telegram_id }}
            </span>
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold
                {{ $conversation->status === 'open' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                {{ ucfirst($conversation->status) }}
            </span>
            @if($conversation->support_banned)
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                🚫 Support Banned
            </span>
            @endif
        </div>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.support.index') }}"
           class="px-4 py-2 rounded-lg border border-gray-300 text-gray-600 text-sm hover:bg-gray-50 transition">
            ← Back
        </a>
        @if($conversation->status === 'open')
        <form method="POST" action="{{ route('admin.support.close', $conversation->id) }}">
            @csrf
            <button type="submit"
                    class="px-4 py-2 rounded-lg bg-gray-200 text-gray-700 text-sm hover:bg-gray-300 transition">
                Close Conversation
            </button>
        </form>
        @endif
        @if(!$conversation->support_banned)
        <form method="POST" action="{{ route('admin.support.ban', $conversation->id) }}"
              onsubmit="return confirm('Ban this user from support? They will no longer be able to send support messages.')">
            @csrf
            <button type="submit"
                    class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-sm font-semibold transition">
                🚫 Ban from Support
            </button>
        </form>
        @else
        <form method="POST" action="{{ route('admin.support.unban', $conversation->id) }}">
            @csrf
            <button type="submit"
                    class="px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-semibold transition">
                ✅ Unban from Support
            </button>
        </form>
        @endif
    </div>
</div>

{{-- Messages --}}
<div class="bg-white rounded-xl shadow p-5 mb-5 flex flex-col gap-3 max-h-[60vh] overflow-y-auto" id="messages-container">
    @forelse($conversation->messages->sortBy('created_at') as $msg)
        @if($msg->sender_type === 'user')
        {{-- User message: left --}}
        <div class="flex items-end gap-2 max-w-[75%]">
            <div class="w-7 h-7 rounded-full bg-purple-200 flex items-center justify-center flex-shrink-0">
                <span class="text-purple-700 text-xs font-bold">U</span>
            </div>
            <div>
                <div class="bg-purple-100 text-gray-800 rounded-2xl rounded-bl-none px-1 py-1 text-sm overflow-hidden">
                    @if($msg->file_id && in_array($msg->media_type, ['photo', 'gif', 'animation']))
                        <img src="{{ route('admin.support.media', $msg->id) }}"
                             alt="{{ $msg->media_type }}"
                             class="rounded-xl max-w-xs max-h-64 object-cover block">
                        @if($msg->message)
                            <p class="px-3 py-1.5 text-sm">{{ $msg->message }}</p>
                        @endif
                    @elseif($msg->file_id && in_array($msg->media_type, ['document', 'video', 'audio', 'voice', 'sticker']))
                        <div class="flex items-center gap-2 px-3 py-2">
                            <span class="text-lg">
                                @if($msg->media_type === 'document') 📄
                                @elseif($msg->media_type === 'video') 🎥
                                @elseif($msg->media_type === 'audio' || $msg->media_type === 'voice') 🎵
                                @elseif($msg->media_type === 'sticker') 🎭
                                @else 📎
                                @endif
                            </span>
                            <a href="{{ route('admin.support.media', $msg->id) }}"
                               target="_blank"
                               class="text-purple-700 underline text-sm font-medium">
                                View {{ ucfirst($msg->media_type) }}
                            </a>
                        </div>
                        @if($msg->message)
                            <p class="px-3 pb-2 text-sm">{{ $msg->message }}</p>
                        @endif
                    @else
                        <div class="px-4 py-2.5">{{ $msg->message }}</div>
                    @endif
                </div>
                <p class="text-xs text-gray-400 mt-0.5 pl-1">
                    User &middot; {{ $msg->created_at->format('d M Y, H:i') }}
                </p>
            </div>
        </div>
        @else
        {{-- Admin message: right --}}
        <div class="flex items-end gap-2 max-w-[75%] self-end flex-row-reverse ml-auto">
            <div class="w-7 h-7 rounded-full bg-gray-300 flex items-center justify-center flex-shrink-0">
                <span class="text-gray-600 text-xs font-bold">A</span>
            </div>
            <div>
                <div class="bg-gray-200 text-gray-800 rounded-2xl rounded-br-none px-1 py-1 text-sm overflow-hidden">
                    @if($msg->file_id && in_array($msg->media_type, ['photo', 'gif', 'animation']))
                        <img src="{{ route('admin.support.media', $msg->id) }}"
                             alt="{{ $msg->media_type }}"
                             class="rounded-xl max-w-xs max-h-64 object-cover block">
                        @if($msg->message)
                            <p class="px-3 py-1.5 text-sm">{{ $msg->message }}</p>
                        @endif
                    @else
                        <div class="px-4 py-2.5">{{ $msg->message }}</div>
                    @endif
                </div>
                <p class="text-xs text-gray-400 mt-0.5 text-right pr-1">
                    Admin &middot; {{ $msg->created_at->format('d M Y, H:i') }}
                </p>
            </div>
        </div>
        @endif
    @empty
        <p class="text-center text-gray-400 py-8">No messages in this conversation yet.</p>
    @endforelse
</div>

{{-- Reply form --}}
@if($conversation->status === 'open')
<div class="bg-white rounded-xl shadow p-5">
    <h4 class="font-semibold text-gray-700 mb-3">Send Reply</h4>
    <form method="POST" action="{{ route('admin.support.reply', $conversation->id) }}"
          enctype="multipart/form-data">
        @csrf
        <div class="mb-3">
            <textarea
                name="reply"
                rows="4"
                maxlength="2000"
                placeholder="Type your reply here (optional if sending an image)..."
                class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 resize-y @error('reply') border-red-400 @enderror"
            >{{ old('reply') }}</textarea>
            @error('reply')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror
        </div>
        {{-- Image attachment --}}
        <div class="mb-4">
            <label class="block text-xs font-medium text-gray-500 mb-1.5">
                <i class="fas fa-image mr-1"></i> Attach Image (optional)
            </label>
            <input type="file" name="image" id="reply-image-input" accept="image/*"
                   class="block w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100 @error('image') border border-red-400 rounded-lg @enderror">
            @error('image')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror
            <div id="image-preview-wrap" class="hidden mt-2 relative inline-block">
                <img id="image-preview" src="" alt="Preview"
                     class="max-h-40 rounded-lg border border-gray-200 object-cover">
                <button type="button" id="remove-image"
                        class="absolute -top-2 -right-2 w-5 h-5 bg-red-500 text-white rounded-full text-xs flex items-center justify-center hover:bg-red-600 transition">
                    &times;
                </button>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit"
                    class="px-6 py-2.5 bg-purple-700 hover:bg-purple-800 text-white text-sm font-semibold rounded-lg transition">
                <i class="fas fa-paper-plane mr-1.5"></i> Send Reply
            </button>
        </div>
    </form>
</div>
@else
<div class="bg-gray-50 border border-gray-200 rounded-xl p-4 text-center text-gray-500 text-sm">
    This conversation is closed. Reopen it via the bot or by receiving a new user message.
</div>
@endif

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Auto-scroll messages to bottom
        const container = document.getElementById('messages-container');
        if (container) container.scrollTop = container.scrollHeight;

        // Image preview for reply form
        const input   = document.getElementById('reply-image-input');
        const wrap    = document.getElementById('image-preview-wrap');
        const preview = document.getElementById('image-preview');
        const remove  = document.getElementById('remove-image');

        if (input) {
            input.addEventListener('change', function () {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = e => {
                        preview.src = e.target.result;
                        wrap.classList.remove('hidden');
                    };
                    reader.readAsDataURL(file);
                }
            });
        }

        if (remove) {
            remove.addEventListener('click', function () {
                input.value = '';
                preview.src = '';
                wrap.classList.add('hidden');
            });
        }
    });
</script>

@endsection
