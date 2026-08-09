@extends('admin.layouts.app')
@section('title', 'Users')
@section('page-title', 'Manage Users')

@section('content')

<div class="bg-white rounded-xl shadow">
    <div class="px-6 py-4 border-b flex items-center gap-4 flex-wrap">
        <form action="{{ route('admin.users.index') }}" method="GET" class="flex gap-2 flex-1 min-w-0">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search by name, username or Telegram ID..."
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1 focus:ring-2 focus:ring-purple-500 outline-none">
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">All Status</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="banned" {{ request('status') === 'banned' ? 'selected' : '' }}>Banned</option>
            </select>
            <button type="submit" class="bg-purple-700 text-white px-4 py-2 rounded-lg text-sm hover:bg-purple-800 transition">Search</button>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                <tr>
                    <th class="px-4 py-3 text-left">User</th>
                    <th class="px-4 py-3 text-left">Telegram ID</th>
                    <th class="px-4 py-3 text-left">Balance (TRX)</th>
                    <th class="px-4 py-3 text-left">Channel</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3 text-left">Joined</th>
                    <th class="px-4 py-3 text-left">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($users as $user)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800">{{ $user->first_name ?? 'Unknown' }} {{ $user->last_name }}</div>
                        <div class="text-gray-400 text-xs">{{ $user->username ? '@'.$user->username : '—' }}</div>
                    </td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $user->telegram_id }}</td>
                    <td class="px-4 py-3 font-mono text-xs font-semibold">{{ number_format((float)$user->balance, 8) }}</td>
                    <td class="px-4 py-3">
                        @if($user->channel_joined)
                            <span class="px-2 py-1 rounded text-xs bg-green-100 text-green-700">Joined</span>
                        @else
                            <span class="px-2 py-1 rounded text-xs bg-gray-100 text-gray-500">Not Joined</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded text-xs {{ $user->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                            {{ ucfirst($user->status) }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-400 text-xs">{{ $user->created_at->format('Y-m-d') }}</td>
                    <td class="px-4 py-3 flex items-center gap-3">
                        <a href="{{ route('admin.users.show', $user) }}" class="text-purple-600 hover:underline text-xs">View</a>
                        <form action="{{ route('admin.users.destroy', $user) }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button type="button"
                                data-confirm="Delete {{ $user->first_name }}? This cannot be undone."
                                data-confirm-title="Delete User"
                                class="text-red-500 hover:text-red-700 text-xs">Delete</button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">No users found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="px-6 py-4 border-t">
        {{ $users->links() }}
    </div>
</div>

@endsection
