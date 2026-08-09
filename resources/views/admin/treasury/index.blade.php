@extends('admin.layouts.app')
@section('title', 'Treasury')
@section('page-title', 'TRX Treasury')

@section('content')
@php
    $snapshot = $treasury['snapshot'];
    $address = (string) config('treasury.address');
    $rate = (float) $treasury['trx_usdt_rate'];
    $rateDisplay = rtrim(rtrim(number_format($rate, 8, '.', ''), '0'), '.');
    $rateSyncedAt = $treasury['trx_usdt_rate_synced_at'];
@endphp
<div class="space-y-5">
    <div class="bg-white rounded-xl shadow p-6">
        <div class="grid gap-5 md:grid-cols-[1fr_auto] md:items-center">
            <div class="min-w-0">
                <div class="text-xs text-gray-500">Public TRON address</div>
                <div class="mt-1 flex items-center gap-2">
                    <div id="treasury-address" class="font-mono break-all text-sm md:text-base">{{ $address ?: 'Not configured' }}</div>
                    @if($address)
                        <button id="copy-treasury-address" type="button" class="shrink-0 inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 text-gray-500 hover:bg-purple-50 hover:text-purple-700" title="Copy treasury address" aria-label="Copy treasury address">
                            <i class="far fa-copy"></i>
                        </button>
                    @endif
                </div>

                <div class="mt-5 flex flex-wrap items-baseline gap-3">
                    <div class="text-3xl font-bold"><span id="treasury-balance">{{ \App\Support\TrxAmount::fromSun((int) ($snapshot?->balance_sun ?? 0)) }}</span> TRX</div>
                    <span id="copy-feedback" class="hidden text-xs font-medium text-green-600">Address copied</span>
                </div>
                <div class="mt-1 text-lg font-semibold text-gray-600">
                    ≈ <span id="treasury-usdt-value">{{ number_format((float) $treasury['balance_usdt'], 2, '.', ',') }}</span> USDT
                </div>
                <div class="mt-1 text-xs text-gray-400">
                    Live rate: 1 TRX = <span id="treasury-usdt-rate">{{ $rateDisplay !== '' ? $rateDisplay : '0' }}</span> USDT
                    · updated <span id="treasury-rate-refreshed">{{ $rateSyncedAt ? \Illuminate\Support\Carbon::parse($rateSyncedAt)->diffForHumans() : 'never' }}</span>
                </div>
                <div id="treasury-health" class="text-sm {{ $snapshot?->signer_healthy ? 'text-green-600' : 'text-amber-600' }}">
                    Signer {{ $snapshot?->signer_healthy ? 'healthy' : 'unavailable' }} · balance refreshed <span id="treasury-refreshed">{{ $snapshot?->refreshed_at?->diffForHumans() ?? 'never' }}</span>
                </div>
                <div class="mt-2 text-xs text-gray-400">Balance refreshes automatically every minute.</div>
            </div>

            @if($address)
                <div class="justify-self-start md:justify-self-end">
                    <div id="treasury-qr" class="rounded-xl border border-gray-200 bg-white p-2" aria-label="Treasury address QR code"></div>
                    <div class="mt-1 text-center text-[11px] text-gray-400">Scan address</div>
                </div>
            @endif
        </div>
    </div>

    <div class="grid md:grid-cols-3 gap-4">
        @foreach([
            'Pending requests' => $treasury['pending_count'],
            'Pending gross' => $treasury['pending_gross'].' TRX',
            'Pending net' => $treasury['pending_net'].' TRX',
            'Pending fees' => $treasury['pending_fees'].' TRX',
            'Processing' => \App\Support\TrxAmount::fromSun($treasury['processing_sun']).' TRX',
            'Broadcast unconfirmed' => \App\Support\TrxAmount::fromSun($treasury['broadcast_sun']).' TRX',
            'Available after reserve' => \App\Support\TrxAmount::fromSun($treasury['available_sun']).' TRX',
            'Confirmed payouts' => \App\Support\TrxAmount::fromSun($treasury['confirmed_sun']).' TRX',
            'Failed / review' => $treasury['review_count'],
        ] as $label => $value)
            <div class="bg-white rounded-xl shadow p-4">
                <div class="text-xs text-gray-500">{{ $label }}</div>
                <div class="text-xl font-semibold">{{ $value }}</div>
            </div>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
@if($address)
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
@endif
<script>
(function () {
    const address = @json($address);
    const copyButton = document.getElementById('copy-treasury-address');
    const feedback = document.getElementById('copy-feedback');

    if (address && window.QRCode) {
        new QRCode(document.getElementById('treasury-qr'), {
            text: address,
            width: 112,
            height: 112,
            colorDark: '#111827',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M,
        });
    }

    copyButton?.addEventListener('click', async function () {
        try {
            await navigator.clipboard.writeText(address);
            feedback?.classList.remove('hidden');
            setTimeout(() => feedback?.classList.add('hidden'), 1800);
        } catch (_) {
            const input = document.createElement('textarea');
            input.value = address;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            input.remove();
        }
    });

    async function refreshTreasuryBalance() {
        try {
            const response = await fetch(@json(route('admin.treasury.status')), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) return;
            const data = await response.json();
            document.getElementById('treasury-balance').textContent = data.balance;
            document.getElementById('treasury-usdt-value').textContent = data.balance_usdt;
            document.getElementById('treasury-usdt-rate').textContent = data.trx_usdt_rate || '0';
            document.getElementById('treasury-rate-refreshed').textContent = data.rate_refreshed_at;
            document.getElementById('treasury-refreshed').textContent = data.refreshed_at;
            const health = document.getElementById('treasury-health');
            health.firstChild.textContent = data.signer_healthy ? 'Signer healthy · balance refreshed ' : 'Signer unavailable · balance refreshed ';
            health.classList.toggle('text-green-600', data.signer_healthy);
            health.classList.toggle('text-amber-600', !data.signer_healthy);
        } catch (_) {
            // Keep the last known safe snapshot on screen.
        }
    }

    setInterval(refreshTreasuryBalance, 60000);
})();
</script>
@endpush
