@extends('admin.layouts.app')
@section('title', 'Support Chats')
@section('page-title', 'Support Chats')

@section('content')

<div class="bg-white rounded-xl shadow overflow-hidden">
    <div class="px-6 py-4 border-b flex items-center justify-between">
        <h3 class="font-semibold text-gray-700">All Conversations</h3>
        @if($unreadTotal > 0)
            <span class="bg-red-500 text-white text-xs font-semibold px-2.5 py-1 rounded-full">
                {{ $unreadTotal }} unread
            </span>
        @endif
    </div>

    @forelse($conversations as $conv)
    <a href="{{ route('admin.support.show', $conv->id) }}"
       class="flex items-center gap-4 px-6 py-4 border-b hover:bg-gray-50 transition last:border-b-0">

        {{-- Avatar / initials --}}
        <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center flex-shrink-0">
            <span class="text-purple-700 font-bold text-sm">
                {{ strtoupper(substr($conv->first_name ?? $conv->telegram_id, 0, 1)) }}
            </span>
        </div>

        {{-- Main info --}}
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2">
                <span class="font-medium text-gray-800">
                    {{ $conv->first_name ?? 'Unknown' }}
                    @if($conv->last_name) {{ $conv->last_name }} @endif
                </span>
                @if($conv->username)
                    <span class="text-gray-400 text-sm">{{ '@'.$conv->username }}</span>
                @endif
                <span class="text-gray-400 text-xs font-mono">{{ $conv->telegram_id }}</span>
                @if($conv->status === 'closed')
                    <span class="px-1.5 py-0.5 rounded text-xs bg-gray-100 text-gray-500">Closed</span>
                @endif
            </div>
            <p class="text-sm text-gray-500 truncate mt-0.5">
                {{ $conv->last_message ? Str::limit($conv->last_message, 50) : '—' }}
            </p>
        </div>

        {{-- Right side: time + unread badge --}}
        <div class="flex flex-col items-end gap-1 flex-shrink-0">
            <span class="text-xs text-gray-400">
                @if($conv->last_message_at)
                    {{ $conv->last_message_at->diffForHumans() }}
                @else
                    {{ $conv->created_at->diffForHumans() }}
                @endif
            </span>
            @if($conv->unread_admin_count > 0)
                <span class="bg-purple-600 text-white text-xs font-bold rounded-full px-1.5 py-0.5 min-w-[20px] text-center">
                    {{ $conv->unread_admin_count }}
                </span>
            @endif
        </div>
    </a>
    @empty
    <div class="px-6 py-12 text-center text-gray-400">
        <i class="fas fa-comments text-4xl mb-3 opacity-30"></i>
        <p>No support conversations yet.</p>
    </div>
    @endforelse
</div>

@endsection
