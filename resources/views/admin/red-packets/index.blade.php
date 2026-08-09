@extends('admin.layouts.app')
@section('title', 'Red Packets')
@section('page-title', 'Red Packets')

@section('content')
<div class="space-y-6">

    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-sm">{{ session('error') }}</div>
    @endif

    {{-- ── Two-column layout ─────────────────────────────────────────────── --}}
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">

        {{-- ── LEFT: Admin Red Packet Tasks ─────────────────────────────── --}}
        <div class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-gray-800">🎁 Admin Red Packet Tasks</h2>
                <button id="btnOpenModal"
                        class="bg-purple-700 hover:bg-purple-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition">
                    + Add Red Packet
                </button>
            </div>

            {{-- Compact task list — click a row to expand its detail ------}}
            <div class="bg-white rounded-xl shadow overflow-hidden">
                @if($adminTasks->isEmpty())
                    <div class="px-6 py-8 text-center text-gray-400 text-sm">
                        No admin red packet tasks yet. Click "+ Add Red Packet" to create one.
                    </div>
                @else
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 border-b">
                            <tr>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">#</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Title</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Pool</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Claims</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Status</th>
                                <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($adminTasks as $task)
                            {{-- ── Compact row (always visible) ────────────── --}}
                            <tr class="hover:bg-purple-50 cursor-pointer transition"
                                onclick="toggleTaskDetail({{ $task->id }})">
                                <td class="px-3 py-2.5 text-gray-400 font-mono text-xs">#{{ $task->id }}</td>
                                <td class="px-3 py-2.5 text-gray-800 font-medium text-xs">
                                    {{ $task->title ?: '—' }}
                                </td>
                                <td class="px-3 py-2.5 text-xs">
                                    <span class="text-purple-700 font-semibold">{{ number_format((float)$task->total_trx_reward_pool, 2) }}</span>
                                    <span class="text-gray-400"> / </span>
                                    <span class="text-green-600">{{ number_format($task->display_balance, 2) }} TRX</span>
                                </td>
                                <td class="px-3 py-2.5 text-xs text-gray-700">
                                    {{ $task->claimed_count }} / {{ $task->total_claims }}
                                </td>
                                <td class="px-3 py-2.5">
                                    @if($task->status === 'active')
                                        <span class="bg-green-100 text-green-700 text-xs font-semibold px-2 py-0.5 rounded-full">Active</span>
                                    @elseif($task->status === 'completed')
                                        <span class="bg-blue-100 text-blue-700 text-xs font-semibold px-2 py-0.5 rounded-full">Completed</span>
                                    @else
                                        <span class="bg-gray-100 text-gray-500 text-xs font-semibold px-2 py-0.5 rounded-full">Inactive</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5" onclick="event.stopPropagation()">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        {{-- Edit --}}
                                        <button type="button"
                                            onclick="openEditModal({{ $task->id }}, {{ json_encode($task->title ?? '') }}, {{ $task->total_claims }}, {{ (float)$task->total_trx_reward_pool }}, {{ json_encode($task->claim_link_url ?? '') }})"
                                            class="text-xs text-blue-600 hover:text-blue-800 font-medium border border-blue-200 rounded px-2 py-1 transition">
                                            Edit
                                        </button>
                                        {{-- Toggle --}}
                                        @if($task->status !== 'completed')
                                        <form action="{{ route('admin.red-packets.admin-task.toggle', $task) }}" method="POST">
                                            @csrf
                                            <button class="text-xs text-orange-600 hover:text-orange-800 font-medium border border-orange-200 rounded px-2 py-1 transition">
                                                {{ $task->status === 'active' ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>
                                        @endif
                                        {{-- Delete --}}
                                        <form id="del-task-{{ $task->id }}"
                                              action="{{ route('admin.red-packets.admin-task.destroy', $task) }}" method="POST">
                                            @csrf @method('DELETE')
                                            <button type="button"
                                                data-confirm="Delete task #{{ $task->id }}? All claim history will be removed."
                                                data-confirm-title="Delete Task"
                                                data-confirm-form="del-task-{{ $task->id }}"
                                                class="text-xs text-red-500 hover:text-red-700 font-medium border border-red-200 rounded px-2 py-1 transition">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>

                            {{-- ── Expanded detail (hidden by default) ─────── --}}
                            <tr id="detail-{{ $task->id }}" class="hidden bg-purple-50">
                                <td colspan="6" class="px-4 py-4">
                                    <div class="grid grid-cols-2 gap-3 text-sm mb-3">
                                        <div class="bg-white rounded-lg p-3 border border-purple-100">
                                            <p class="text-gray-400 text-xs mb-0.5">Total Reward Pool</p>
                                            <p class="font-bold text-purple-700">{{ number_format((float)$task->total_trx_reward_pool, 2) }} TRX</p>
                                        </div>
                                        <div class="bg-white rounded-lg p-3 border border-green-100">
                                            <p class="text-gray-400 text-xs mb-0.5">Available Balance</p>
                                            <p class="font-bold text-green-700">{{ number_format($task->display_balance, 2) }} TRX</p>
                                            <p class="text-xs text-gray-400">auto-calculated</p>
                                        </div>
                                        <div class="bg-white rounded-lg p-3 border border-gray-100">
                                            <p class="text-gray-400 text-xs mb-0.5">Total Claims</p>
                                            <p class="font-bold text-gray-800">{{ $task->total_claims }}</p>
                                        </div>
                                        <div class="bg-white rounded-lg p-3 border border-gray-100">
                                            <p class="text-gray-400 text-xs mb-0.5">Claimed / Remaining</p>
                                            <p class="font-bold text-gray-800">{{ $task->claimed_count }} / {{ $task->remaining_claims }}</p>
                                        </div>
                                    </div>

                                    @if($task->claim_link_url)
                                    <div class="bg-white rounded-lg px-3 py-2 border border-gray-100 mb-2">
                                        <p class="text-xs text-gray-400 mb-1">Destination Link</p>
                                        <code class="text-xs text-blue-700 break-all">{{ $task->claim_link_url }}</code>
                                    </div>
                                    @endif

                                    @if($task->claimLink())
                                    <div class="bg-white rounded-lg px-3 py-2 border border-gray-100">
                                        <p class="text-xs text-gray-400 mb-1">Claim Link (Telegram deep link)</p>
                                        <code class="text-xs text-purple-700 break-all">{{ $task->claimLink() }}</code>
                                    </div>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            {{-- Recent admin task claims --}}
            @if($recentAdminClaims->count() > 0)
            <div class="bg-white rounded-xl shadow overflow-hidden">
                <div class="px-4 py-3 border-b bg-gray-50">
                    <h3 class="text-sm font-semibold text-gray-700">Recent Admin Task Claims</h3>
                </div>
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">User</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Amount</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Balance After</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Claimed At</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach($recentAdminClaims as $claim)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2">
                                <span class="font-medium text-gray-800">{{ $claim->user->first_name ?? 'User' }}</span>
                                <span class="text-gray-400 text-xs ml-1">{{ $claim->telegram_id }}</span>
                            </td>
                            <td class="px-3 py-2 font-mono text-green-700 font-medium text-xs">+{{ number_format((float)$claim->amount, 4) }} TRX</td>
                            <td class="px-3 py-2 font-mono text-gray-600 text-xs">{{ number_format((float)$claim->balance_after, 4) }} TRX</td>
                            <td class="px-3 py-2 text-gray-500 text-xs">{{ $claim->claimed_at?->format('m-d H:i') ?? $claim->created_at->format('m-d H:i') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>

        {{-- ── RIGHT: User Bought Red Packets ───────────────────────────── --}}
        <div class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-gray-800">🧧 User Bought Red Packets</h2>
                <span class="text-xs text-gray-400">{{ $userBatches->total() + $legacyUserPackets->count() }} records</span>
            </div>

            @if($userBatches->total() > 0)
            <div class="bg-white rounded-xl shadow overflow-hidden">
                <div class="px-4 py-3 border-b bg-gray-50">
                    <h3 class="text-sm font-semibold text-gray-700">Batches (Grouped)</h3>
                </div>
                <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Sender</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Total</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Packets</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Claimed</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Status</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Created</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach($userBatches as $batch)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2">
                                <p class="font-medium text-gray-800 text-xs">{{ $batch->sender->first_name ?? 'User' }}</p>
                                <p class="text-gray-400 text-xs">{{ $batch->sender_telegram_id }}</p>
                            </td>
                            <td class="px-3 py-2 font-mono text-purple-700 font-medium text-xs">{{ number_format((float)$batch->total_amount, 4) }} TRX</td>
                            <td class="px-3 py-2 text-gray-700 text-xs">{{ $batch->packets_count }}</td>
                            <td class="px-3 py-2 text-gray-700 text-xs">{{ $batch->claimed_count }}</td>
                            <td class="px-3 py-2">
                                @if($batch->status === 'active')
                                    <span class="bg-green-100 text-green-700 text-xs font-semibold px-2 py-0.5 rounded-full">Active</span>
                                @elseif($batch->status === 'completed')
                                    <span class="bg-blue-100 text-blue-700 text-xs font-semibold px-2 py-0.5 rounded-full">Done</span>
                                @else
                                    <span class="bg-gray-100 text-gray-600 text-xs font-semibold px-2 py-0.5 rounded-full">{{ ucfirst($batch->status) }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-gray-500 text-xs">{{ $batch->created_at->format('m-d H:i') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
                @if($userBatches->hasPages())
                <div class="px-4 py-3 border-t">{{ $userBatches->links() }}</div>
                @endif
            </div>
            @endif

            @if($legacyUserPackets->count() > 0)
            <div class="bg-white rounded-xl shadow overflow-hidden">
                <div class="px-4 py-3 border-b bg-gray-50">
                    <h3 class="text-sm font-semibold text-gray-700">Individual User Packets <span class="text-gray-400 font-normal text-xs">(legacy)</span></h3>
                </div>
                <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">ID</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">From</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Amount</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Claimed</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Status</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Expires</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach($legacyUserPackets as $packet)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2 text-gray-400 font-mono text-xs">#{{ $packet->id }}</td>
                            <td class="px-3 py-2 text-gray-700 text-xs">{{ $packet->from_name }}</td>
                            <td class="px-3 py-2 font-mono text-purple-700 text-xs">{{ number_format((float)$packet->reward_trx, 4) }} TRX</td>
                            <td class="px-3 py-2 text-gray-600 text-xs">{{ $packet->claims_count }} / {{ $packet->total_count }}</td>
                            <td class="px-3 py-2">
                                @if($packet->status === 'active')
                                    <span class="bg-green-100 text-green-700 text-xs px-2 py-0.5 rounded-full">Active</span>
                                @else
                                    <span class="bg-gray-100 text-gray-500 text-xs px-2 py-0.5 rounded-full">Inactive</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-gray-500 text-xs">
                                @if($packet->expires_at)
                                    {{ $packet->expires_at->format('m-d H:i') }}
                                    @if($packet->expires_at->isPast())
                                        <span class="text-red-400">(exp)</span>
                                    @endif
                                @else —
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>
            @endif

            @if($userBatches->total() === 0 && $legacyUserPackets->count() === 0)
            <div class="bg-white rounded-xl shadow p-6 text-center text-gray-400 text-sm">
                No user-bought red packets yet.
            </div>
            @endif
        </div>
    </div>

    {{-- ── Activity Log ───────────────────────────────────────────────────── --}}
    @if($activityLogs->count() > 0)
    <div class="bg-white rounded-xl shadow overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50">
            <h3 class="text-sm font-semibold text-gray-700">Red Packet Activity Log</h3>
        </div>
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 border-b">
                <tr>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">Type</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">Telegram ID</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">Amount</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">Reference</th>
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">Time</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @foreach($activityLogs as $log)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2">
                        @php
                            $typeColors = [
                                'admin_task_claim'   => 'bg-purple-100 text-purple-700',
                                'user_packet_create' => 'bg-orange-100 text-orange-700',
                                'user_packet_claim'  => 'bg-green-100 text-green-700',
                            ];
                            $color = $typeColors[$log->type] ?? 'bg-gray-100 text-gray-600';
                        @endphp
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $color }}">{{ str_replace('_', ' ', $log->type) }}</span>
                    </td>
                    <td class="px-4 py-2 text-gray-600 text-xs">{{ $log->telegram_id ?? '—' }}</td>
                    <td class="px-4 py-2 font-mono text-xs {{ $log->amount > 0 ? 'text-green-700' : 'text-red-500' }}">
                        @if($log->amount !== null) {{ number_format((float)$log->amount, 4) }} TRX @else — @endif
                    </td>
                    <td class="px-4 py-2 text-gray-400 font-mono text-xs">{{ Str::limit($log->reference ?? '—', 40) }}</td>
                    <td class="px-4 py-2 text-gray-500 text-xs">{{ $log->created_at->format('m-d H:i') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

</div>

{{-- ══════════════════════════════════════════════════════════════════════════ --}}
{{-- ── ADD Modal ─────────────────────────────────────────────────────────── --}}
{{-- ══════════════════════════════════════════════════════════════════════════ --}}
<div id="modalOverlay"
     class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center"
     style="display:none">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b bg-gray-50">
            <h3 class="text-base font-bold text-gray-800">Add Admin Red Packet Task</h3>
            <button id="btnCloseModal" class="text-gray-400 hover:text-gray-600 text-xl font-bold leading-none">&times;</button>
        </div>

        <div id="modalErrors" class="hidden px-6 pt-4">
            <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-sm space-y-1" id="modalErrorList"></div>
        </div>

        <form id="modalForm" class="px-6 py-5 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Title <span class="text-gray-400 font-normal">(optional)</span></label>
                <input type="text" name="title" placeholder="e.g. Daily Reward Pool"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Total Claims <span class="text-red-400">*</span></label>
                    <input type="number" name="total_claims" value="25" min="1" max="100000"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <p class="text-xs text-gray-400 mt-1">How many users can claim</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Total TRX Reward Pool <span class="text-red-400">*</span></label>
                    <input type="number" step="0.00000001" name="total_trx_reward_pool" value="0" min="0.00000001"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <p class="text-xs text-gray-400 mt-1">Total TRX to distribute</p>
                </div>
            </div>
            <div class="bg-purple-50 rounded-lg px-4 py-3 text-sm text-purple-800">
                <strong>Display Balance (auto-calculated):</strong>
                <span id="previewBalance">0.00</span> TRX
                <br>
                <span class="text-xs text-purple-600">= Total Pool − Already Claimed (starts at full pool)</span>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Destination Link <span class="text-gray-400 font-normal">(optional)</span>
                </label>
                <input type="url" name="claim_link_url" placeholder="https://t.me/yourchannel"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                <p class="text-xs text-gray-400 mt-1">
                    When set, bot generates a per-user tracking link with 5-second countdown before crediting.
                </p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select name="status"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive (waiting)</option>
                </select>
            </div>
            <div class="flex gap-3 pt-1">
                <button type="submit" id="btnModalSubmit"
                        class="flex-1 bg-purple-700 hover:bg-purple-800 text-white px-6 py-2.5 rounded-lg text-sm font-medium transition">
                    Create Task
                </button>
                <button type="button" id="btnCancelModal"
                        class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-5 py-2.5 rounded-lg text-sm font-medium transition">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════════════════════════ --}}
{{-- ── EDIT Modal ────────────────────────────────────────────────────────── --}}
{{-- ══════════════════════════════════════════════════════════════════════════ --}}
<div id="editModalOverlay"
     class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center"
     style="display:none">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b bg-gray-50">
            <h3 class="text-base font-bold text-gray-800">Edit Admin Red Packet Task</h3>
            <button id="btnCloseEditModal" class="text-gray-400 hover:text-gray-600 text-xl font-bold leading-none">&times;</button>
        </div>

        <div id="editModalErrors" class="hidden px-6 pt-4">
            <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-sm space-y-1" id="editModalErrorList"></div>
        </div>

        <form id="editModalForm" class="px-6 py-5 space-y-4">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Title <span class="text-gray-400 font-normal">(optional)</span></label>
                <input type="text" name="title" id="editTitle" placeholder="e.g. Daily Reward Pool"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Total Claims <span class="text-red-400">*</span></label>
                    <input type="number" name="total_claims" id="editTotalClaims" min="1" max="100000"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Total TRX Pool <span class="text-red-400">*</span></label>
                    <input type="number" step="0.00000001" name="total_trx_reward_pool" id="editPool" min="0.00000001"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
                </div>
            </div>
            <div class="bg-blue-50 rounded-lg px-4 py-3 text-sm text-blue-800">
                <i class="fas fa-info-circle mr-1"></i>
                After saving, status is set <b>automatically</b>:
                <ul class="text-xs mt-1 space-y-0.5 text-blue-700 list-disc ml-4">
                    <li>Active — if new limits ≥ already claimed/distributed</li>
                    <li>Inactive — if you reduce below what's already been claimed</li>
                </ul>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Destination Link <span class="text-gray-400 font-normal">(optional)</span>
                </label>
                <input type="url" name="claim_link_url" id="editClaimLinkUrl" placeholder="https://t.me/yourchannel"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 outline-none">
            </div>
            <div class="flex gap-3 pt-1">
                <button type="submit" id="btnEditModalSubmit"
                        class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 rounded-lg text-sm font-medium transition">
                    Save Changes
                </button>
                <button type="button" id="btnCancelEditModal"
                        class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-5 py-2.5 rounded-lg text-sm font-medium transition">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
// ── Task row expand/collapse ───────────────────────────────────────────────
function toggleTaskDetail(taskId) {
    const row = document.getElementById('detail-' + taskId);
    if (!row) return;
    row.classList.toggle('hidden');
}

// ── ADD Modal ─────────────────────────────────────────────────────────────
(function () {
    const overlay   = document.getElementById('modalOverlay');
    const form      = document.getElementById('modalForm');
    const errDiv    = document.getElementById('modalErrors');
    const errList   = document.getElementById('modalErrorList');
    const preview   = document.getElementById('previewBalance');
    const poolInput = form ? form.querySelector('[name="total_trx_reward_pool"]') : null;

    function openModal()  { if (overlay) overlay.style.display = 'flex'; }
    function closeModal() {
        if (overlay) overlay.style.display = 'none';
        if (form)    form.reset();
        hideErrors();
        if (preview) preview.textContent = '0.00';
    }
    function hideErrors() { errDiv && errDiv.classList.add('hidden'); }
    function showErrors(errors) {
        if (!errDiv || !errList) return;
        errList.innerHTML = errors.map(e => '<div>' + e + '</div>').join('');
        errDiv.classList.remove('hidden');
    }

    document.getElementById('btnOpenModal')?.addEventListener('click', openModal);
    document.getElementById('btnCloseModal')?.addEventListener('click', closeModal);
    document.getElementById('btnCancelModal')?.addEventListener('click', closeModal);
    overlay?.addEventListener('click', function(e) { if (e.target === overlay) closeModal(); });

    poolInput?.addEventListener('input', function () {
        const v = parseFloat(this.value) || 0;
        if (preview) preview.textContent = v.toFixed(2);
    });

    form?.addEventListener('submit', function (e) {
        e.preventDefault();
        hideErrors();
        const btn = document.getElementById('btnModalSubmit');
        btn.disabled    = true;
        btn.textContent = 'Creating…';

        fetch('{{ route('admin.red-packets.admin-task.store') }}', {
            method:  'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '{{ csrf_token() }}',
                'Accept':       'application/json',
            },
            body: new FormData(form),
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                window.location.reload();
            } else {
                const errs = data.errors
                    ? Object.values(data.errors).flat()
                    : [data.message || 'An error occurred.'];
                showErrors(errs);
            }
        })
        .catch(() => showErrors(['Network error. Please try again.']))
        .finally(() => { btn.disabled = false; btn.textContent = 'Create Task'; });
    });
})();

// ── EDIT Modal ────────────────────────────────────────────────────────────
(function () {
    const overlay    = document.getElementById('editModalOverlay');
    const form       = document.getElementById('editModalForm');
    const errDiv     = document.getElementById('editModalErrors');
    const errList    = document.getElementById('editModalErrorList');
    let   currentId  = null;

    function closeModal() {
        if (overlay) overlay.style.display = 'none';
        if (form)    form.reset();
        hideErrors();
        currentId = null;
    }
    function hideErrors() { errDiv && errDiv.classList.add('hidden'); }
    function showErrors(errors) {
        if (!errDiv || !errList) return;
        errList.innerHTML = errors.map(e => '<div>' + e + '</div>').join('');
        errDiv.classList.remove('hidden');
    }

    document.getElementById('btnCloseEditModal')?.addEventListener('click', closeModal);
    document.getElementById('btnCancelEditModal')?.addEventListener('click', closeModal);
    overlay?.addEventListener('click', function(e) { if (e.target === overlay) closeModal(); });

    form?.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!currentId) return;
        hideErrors();
        const btn = document.getElementById('btnEditModalSubmit');
        btn.disabled    = true;
        btn.textContent = 'Saving…';

        const url  = '/admin/red-packets/admin-task/' + currentId;
        const body = new FormData(form);
        // FormData with _method=PUT is not always respected by Laravel without spoofing
        fetch(url, {
            method:  'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '{{ csrf_token() }}',
                'Accept':       'application/json',
                'X-HTTP-Method-Override': 'PUT',
            },
            body: body,
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                window.location.reload();
            } else {
                const errs = data.errors
                    ? Object.values(data.errors).flat()
                    : [data.message || 'An error occurred.'];
                showErrors(errs);
            }
        })
        .catch(() => showErrors(['Network error. Please try again.']))
        .finally(() => { btn.disabled = false; btn.textContent = 'Save Changes'; });
    });

    // Called from each row's Edit button
    window.openEditModal = function (id, title, totalClaims, pool, linkUrl) {
        currentId = id;
        document.getElementById('editTitle').value        = title || '';
        document.getElementById('editTotalClaims').value  = totalClaims;
        document.getElementById('editPool').value         = pool;
        document.getElementById('editClaimLinkUrl').value = linkUrl || '';
        hideErrors();
        if (overlay) overlay.style.display = 'flex';
    };
})();
</script>
@endpush
@endsection
