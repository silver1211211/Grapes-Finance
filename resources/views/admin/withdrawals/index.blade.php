@extends('admin.layouts.app')
@section('title', 'Withdrawals')
@section('page-title', 'Manage Withdrawals')

@section('content')
<div class="bg-white rounded-xl shadow">

    @if(session('success'))
        <div class="px-6 py-3 bg-green-50 text-green-800 text-sm border-b">✅ {{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="px-6 py-3 bg-red-50 text-red-700 text-sm border-b">⚠ {{ $errors->first() }}</div>
    @endif

    <form id="batch-form" action="{{ route('admin.withdrawals.batch') }}" method="POST">@csrf</form>
    <div class="px-6 py-3 border-b flex gap-3 items-center flex-wrap">
        <button type="button" id="select-all" class="text-sm px-3 py-2 border rounded-lg">Select All Pending</button>
        <button type="button" id="clear-all" class="text-sm px-3 py-2 border rounded-lg">Clear Selection</button>
        <button type="button" id="payout-selected" class="text-sm px-4 py-2 bg-green-700 text-white rounded-lg disabled:opacity-40" disabled>Payout Selected</button>
        <span id="selection-summary" class="text-xs text-gray-500">Nothing selected</span>
    </div>

    <div class="px-6 py-4 border-b">
        <form action="{{ route('admin.withdrawals.index') }}" method="GET" class="flex gap-2 flex-wrap">
            <input type="text" name="search" value="{{ request('search') }}"
                placeholder="Reference, Telegram ID or Wallet..."
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1 min-w-0 focus:ring-2 focus:ring-purple-500 outline-none">
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">All Status</option>
                @foreach(['pending','processing','broadcasted','approved','rejected','failed','review_required','paid','cancelled'] as $s)
                    <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                @endforeach
            </select>
            <button type="submit" class="bg-purple-700 text-white px-4 py-2 rounded-lg text-sm font-medium">Search</button>
            @if(request()->hasAny(['search','status']))
                <a href="{{ route('admin.withdrawals.index') }}" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600 hover:bg-gray-50">Clear</a>
            @endif
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 uppercase text-xs">
                <tr>
                    <th class="px-4 py-3"></th>
                    <th class="px-4 py-3 text-left">Reference</th>
                    <th class="px-4 py-3 text-left">User</th>
                    <th class="px-4 py-3 text-left">Amount</th>
                    <th class="px-4 py-3 text-left">Fee</th>
                    <th class="px-4 py-3 text-left">Total</th>
                    <th class="px-4 py-3 text-left">Wallet</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="px-4 py-3 text-left">Approved/Rejected By</th>
                    <th class="px-4 py-3 text-left">Date</th>
                    <th class="px-4 py-3 text-left">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($withdrawals as $w)
                @php
                    $colors = ['pending'=>'yellow','processing'=>'purple','broadcasted'=>'blue','approved'=>'green','rejected'=>'red','failed'=>'orange','review_required'=>'red','paid'=>'blue','cancelled'=>'gray'];
                    $c = $colors[$w->status] ?? 'gray';
                    $processedBy = $w->approved_by_telegram_id ?? $w->rejected_by_telegram_id;
                    $processedAt = ($w->approved_at ?? $w->rejected_at)?->format('Y-m-d H:i');
                @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3">@if($w->status==='pending' && !$w->withdrawal_batch_id)<input form="batch-form" class="withdrawal-check" type="checkbox" name="withdrawals[]" value="{{ $w->id }}" data-gross="{{ $w->amount }}" data-net="{{ $w->net_amount ?? max(0,$w->amount-$w->fee) }}" data-fee="{{ $w->fee }}">@endif</td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-500 max-w-[140px] truncate" title="{{ $w->reference }}">
                        {{ Str::limit($w->reference, 22) }}
                    </td>
                    <td class="px-4 py-3 text-xs">
                        @if($w->user)
                            <a href="{{ route('admin.users.show', $w->user) }}" class="text-purple-600 hover:underline">
                                {{ $w->user->first_name }} {{ $w->user->last_name }}
                            </a>
                            <div class="text-gray-400 font-mono">{{ $w->telegram_id }}</div>
                        @else
                            <span class="text-gray-400">{{ $w->telegram_id }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 font-mono text-xs font-semibold">{{ number_format((float)($w->net_amount ?? max(0, $w->amount - $w->fee)), 8) }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ number_format((float)($w->fee ?? 0), 8) }}</td>
                    <td class="px-4 py-3 font-mono text-xs font-semibold text-red-700">{{ number_format((float)($w->total_deducted ?? $w->amount), 8) }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-gray-500 max-w-[140px] truncate" title="{{ $w->wallet_address }}">
                        {{ Str::limit($w->wallet_address ?? '—', 20) }}
                    </td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded text-xs bg-{{ $c }}-100 text-{{ $c }}-700 font-medium">
                            {{ ucfirst($w->status) }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500">
                        @if($processedBy)
                            <div class="font-mono">{{ $processedBy }}</div>
                            <div class="text-gray-400">{{ $processedAt }}</div>
                        @else
                            <span class="text-gray-300">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-400 whitespace-nowrap">{{ $w->created_at->format('Y-m-d H:i') }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($w->status === 'pending')
                            <form action="{{ route('admin.withdrawals.approve', $w) }}" method="POST" class="inline" id="approve-form-{{ $w->id }}">
                                @csrf
                                <button type="button"
                                    data-payout-form="approve-form-{{ $w->id }}"
                                    data-payout-count="1"
                                    data-payout-gross="{{ $w->amount }}"
                                    data-payout-net="{{ $w->net_amount ?? max(0,$w->amount-$w->fee) }}"
                                    data-payout-fee="{{ $w->fee }}"
                                    class="payout-trigger text-green-600 hover:underline text-xs font-semibold mr-2">Process</button>
                            </form>
                            <form action="{{ route('admin.withdrawals.reject', $w) }}" method="POST" class="inline" id="reject-form-{{ $w->id }}">
                                @csrf
                                <button type="button"
                                    data-confirm="Reject this withdrawal of {{ number_format((float)$w->amount, 2) }} TRX for {{ $w->telegram_id }}? The balance will be refunded but the limit stays consumed."
                                    data-confirm-title="Reject Withdrawal"
                                    data-confirm-form="reject-form-{{ $w->id }}"
                                    class="text-red-600 hover:underline text-xs font-semibold">Reject</button>
                            </form>
                        @else
                            <span class="text-gray-300 text-xs">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="11" class="px-4 py-8 text-center text-gray-400">No withdrawals found.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="px-6 py-4 border-t">{{ $withdrawals->links() }}</div>
</div>

<div id="payout-modal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center">
    <div class="absolute inset-0 bg-black/50" id="payout-overlay"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 p-6">
        <h3 class="text-lg font-semibold text-gray-900">Confirm TRX Payout</h3>
        <p class="text-sm text-gray-500 mt-1">Review the complete payout summary before processing.</p>

        <dl class="mt-5 space-y-2 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-gray-500">Selected requests</dt><dd id="payout-count" class="font-semibold">0</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-gray-500">Gross deducted</dt><dd id="payout-gross" class="font-mono font-semibold">0 TRX</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-gray-500">Total fees</dt><dd id="payout-fees" class="font-mono font-semibold">0 TRX</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-gray-500">Amount to be paid</dt><dd id="payout-net" class="font-mono font-semibold text-green-700">0 TRX</dd></div>
            <div class="border-t pt-2 flex justify-between gap-4"><dt class="text-gray-500">Treasury balance</dt><dd class="font-mono font-semibold">{{ \App\Support\TrxAmount::fromSun((int)($treasury['snapshot']?->balance_sun ?? 0)) }} TRX</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-gray-500">Balance after payout</dt><dd id="payout-remaining" class="font-mono font-semibold">0 TRX</dd></div>
        </dl>

        <label for="payout-password" class="block text-sm font-medium text-gray-700 mt-5">Payout password</label>
        <input id="payout-password" type="password" autocomplete="current-password"
            class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-purple-500 outline-none"
            placeholder="Enter payout password">
        <p id="payout-password-error" class="hidden text-xs text-red-600 mt-1">Payout password is required.</p>

        <div class="flex justify-end gap-3 mt-6">
            <button type="button" id="payout-cancel" class="px-4 py-2 border rounded-lg text-sm">Cancel</button>
            <button type="button" id="payout-confirm" class="px-4 py-2 bg-green-700 text-white rounded-lg text-sm font-semibold">Confirm Payout</button>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
const withdrawalChecks=[...document.querySelectorAll('.withdrawal-check')], selectionSummary=document.getElementById('selection-summary'), payoutSelected=document.getElementById('payout-selected');
function updateSelection(){const selected=withdrawalChecks.filter(c=>c.checked),sum=k=>selected.reduce((n,c)=>n+Number(c.dataset[k]),0);selectionSummary.textContent=selected.length?`${selected.length} selected • gross ${sum('gross').toFixed(6)} TRX • net ${sum('net').toFixed(6)} TRX • fees ${sum('fee').toFixed(6)} TRX`:'Nothing selected';payoutSelected.disabled=!selected.length;}
withdrawalChecks.forEach(c=>c.addEventListener('change',updateSelection));document.getElementById('select-all').onclick=()=>{withdrawalChecks.forEach(c=>c.checked=true);updateSelection()};document.getElementById('clear-all').onclick=()=>{withdrawalChecks.forEach(c=>c.checked=false);updateSelection()};

const payoutModal=document.getElementById('payout-modal'),payoutPassword=document.getElementById('payout-password'),payoutPasswordError=document.getElementById('payout-password-error');
const treasuryBalance={{ ((int)($treasury['snapshot']?->balance_sun ?? 0))/1000000 }};
let pendingPayoutForm=null;
const formatTrx=n=>Number(n).toFixed(6).replace(/\.?0+$/,'');
function openPayoutModal(form,count,gross,net,fees){pendingPayoutForm=form;document.getElementById('payout-count').textContent=count;document.getElementById('payout-gross').textContent=`${formatTrx(gross)} TRX`;document.getElementById('payout-fees').textContent=`${formatTrx(fees)} TRX`;document.getElementById('payout-net').textContent=`${formatTrx(net)} TRX`;document.getElementById('payout-remaining').textContent=`${formatTrx(Math.max(0,treasuryBalance-net))} TRX`;payoutPassword.value='';payoutPasswordError.classList.add('hidden');payoutModal.style.display='flex';setTimeout(()=>payoutPassword.focus(),0);}
function closePayoutModal(){payoutModal.style.display='none';pendingPayoutForm=null;payoutPassword.value='';}
payoutSelected.addEventListener('click',()=>{const selected=withdrawalChecks.filter(c=>c.checked),sum=k=>selected.reduce((n,c)=>n+Number(c.dataset[k]),0);if(selected.length)openPayoutModal(document.getElementById('batch-form'),selected.length,sum('gross'),sum('net'),sum('fee'));});
document.querySelectorAll('.payout-trigger').forEach(btn=>btn.addEventListener('click',()=>openPayoutModal(document.getElementById(btn.dataset.payoutForm),Number(btn.dataset.payoutCount),Number(btn.dataset.payoutGross),Number(btn.dataset.payoutNet),Number(btn.dataset.payoutFee))));
document.getElementById('payout-cancel').addEventListener('click',closePayoutModal);document.getElementById('payout-overlay').addEventListener('click',closePayoutModal);
document.getElementById('payout-confirm').addEventListener('click',()=>{if(!payoutPassword.value){payoutPasswordError.classList.remove('hidden');payoutPassword.focus();return;}const input=document.createElement('input');input.type='hidden';input.name='payout_password';input.value=payoutPassword.value;pendingPayoutForm.appendChild(input);pendingPayoutForm.submit();});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&payoutModal.style.display!=='none')closePayoutModal();});
setInterval(()=>{if(payoutModal.style.display==='none'&&!withdrawalChecks.some(c=>c.checked))location.reload();},15000);
</script>
@endpush
