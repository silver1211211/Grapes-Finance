@extends('admin.layouts.app')
@section('title', 'Platform Stats Settings')
@section('page-title', 'Platform Stats Settings')

@section('content')
<div class="max-w-2xl space-y-6">

    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif

    {{-- Live DB values --}}
    <div class="bg-white rounded-xl shadow p-5">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">📊 Current Real Database Values</h3>
        <div class="grid grid-cols-3 gap-4 text-center">
            <div class="bg-purple-50 rounded-lg p-3">
                <p class="text-xs text-gray-500">Total Users</p>
                <p class="text-lg font-bold text-purple-700">{{ number_format($realUsers) }}</p>
            </div>
            <div class="bg-purple-50 rounded-lg p-3">
                <p class="text-xs text-gray-500">Total Deposited</p>
                <p class="text-lg font-bold text-purple-700">{{ number_format($realDeposited, 2) }} TRX</p>
            </div>
            <div class="bg-purple-50 rounded-lg p-3">
                <p class="text-xs text-gray-500">Total Withdrawn</p>
                <p class="text-lg font-bold text-purple-700">{{ number_format($realWithdrawn, 2) }} TRX</p>
            </div>
        </div>
    </div>

    {{-- Settings form --}}
    <form action="{{ route('admin.settings.platform-stats.update') }}" method="POST" class="bg-white rounded-xl shadow p-6 space-y-6">
        @csrf

        {{-- Mode --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-3">Display Mode</label>
            <div class="space-y-2">
                @foreach(['real' => ['Real Only', 'Show actual database values only'], 'manual' => ['Manual Only', 'Show only the manually entered values below'], 'combined' => ['Real + Manual', 'Add manual numbers on top of real database values']] as $val => [$label, $desc])
                <label class="flex items-start gap-3 p-3 rounded-lg border cursor-pointer {{ $mode === $val ? 'border-purple-500 bg-purple-50' : 'border-gray-200 hover:border-purple-300' }}">
                    <input type="radio" name="stats_mode" value="{{ $val }}" {{ $mode === $val ? 'checked' : '' }} class="mt-0.5 accent-purple-600">
                    <div>
                        <p class="text-sm font-medium text-gray-800">{{ $label }}</p>
                        <p class="text-xs text-gray-500">{{ $desc }}</p>
                    </div>
                </label>
                @endforeach
            </div>
        </div>

        {{-- Manual values --}}
        <div class="border-t pt-5">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Manual Override Values</label>
            <p class="text-xs text-gray-400 mb-4">Used when mode is "Manual Only" or added on top when "Real + Manual".</p>

            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Total Users <span class="text-gray-400">(extra count)</span></label>
                    <input type="number" name="stats_manual_users" value="{{ $manualUsers }}" min="0" step="1"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Total Deposited <span class="text-gray-400">(TRX)</span></label>
                    <input type="number" name="stats_manual_deposited" value="{{ $manualDeposited }}" min="0" step="0.00000001"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Total Withdrawn <span class="text-gray-400">(TRX)</span></label>
                    <input type="number" name="stats_manual_withdrawn" value="{{ $manualWithdrawn }}" min="0" step="0.00000001"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                </div>
            </div>
        </div>

        <button type="submit" class="bg-purple-700 hover:bg-purple-800 text-white px-6 py-2.5 rounded-lg text-sm font-medium transition">
            Save Settings
        </button>
    </form>
</div>

<script>
document.querySelectorAll('input[name="stats_mode"]').forEach(r => {
    r.addEventListener('change', () => {
        document.querySelectorAll('input[name="stats_mode"]').forEach(el => {
            el.closest('label').className = el.closest('label').className
                .replace('border-purple-500 bg-purple-50', 'border-gray-200 hover:border-purple-300');
        });
        r.closest('label').className = r.closest('label').className
            .replace('border-gray-200 hover:border-purple-300', 'border-purple-500 bg-purple-50');
    });
});
</script>
@endsection
