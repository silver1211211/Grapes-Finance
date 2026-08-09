<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DemoActivityLog;
use App\Models\DemoFakeUser;
use App\Services\DemoActivityService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class DemoActivityController extends Controller
{
    public function __construct(
        private DemoActivityService $demoActivity,
        private SettingsService $settings,
    ) {}

    public function index()
    {
        $cfg             = $this->demoActivity->getSettings();
        $canSend         = $this->demoActivity->canSendNow();
        $depositCount    = $this->demoActivity->getTodayTypeAutoCount('deposit');
        $withdrawalCount = $this->demoActivity->getTodayTypeAutoCount('withdrawal');
        $reinvestCount   = $this->demoActivity->getTodayTypeAutoCount('reinvest');
        $typeStatus      = [
            'deposit'    => $this->demoActivity->canSendTypeNow('deposit', $cfg),
            'withdrawal' => $this->demoActivity->canSendTypeNow('withdrawal', $cfg),
            'reinvest'   => $this->demoActivity->canSendTypeNow('reinvest', $cfg),
        ];
        $typeSchedule    = [
            'deposit'    => $this->demoActivity->getTypeScheduleState('deposit', $cfg),
            'withdrawal' => $this->demoActivity->getTypeScheduleState('withdrawal', $cfg),
            'reinvest'   => $this->demoActivity->getTypeScheduleState('reinvest', $cfg),
        ];
        $logs          = DemoActivityLog::latest()->limit(20)->get();
        $fakeUsers     = DemoFakeUser::latest()->get();
        $rateSyncedAt  = $this->settings->get('trx_usd_rate_synced_at', null);
        $appTimezone   = config('app.timezone', 'UTC');
        $adminTimezone = $this->settings->get('admin_timezone', 'UTC');

        return view('admin.demo-activity.index', compact(
            'cfg', 'canSend',
            'depositCount', 'withdrawalCount', 'reinvestCount',
            'typeStatus', 'typeSchedule',
            'logs', 'fakeUsers', 'rateSyncedAt', 'appTimezone', 'adminTimezone'
        ));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $request->validate([
            'demo_activity_enabled'      => ['required', 'in:active,inactive'],
            'fake_deposit_enabled'       => ['required', 'in:active,inactive'],
            'fake_withdrawal_enabled'    => ['required', 'in:active,inactive'],
            'fake_reinvest_enabled'      => ['required', 'in:active,inactive'],
            // Per-type schedule
            'deposit_posts_per_day'      => ['required', 'integer', 'min:1'],
            'deposit_interval_type'      => ['required', 'in:minutes,hourly,daily'],
            'deposit_interval_value'     => ['required', 'numeric', 'min:0.01'],
            'withdrawal_posts_per_day'   => ['required', 'integer', 'min:1'],
            'withdrawal_interval_type'   => ['required', 'in:minutes,hourly,daily'],
            'withdrawal_interval_value'  => ['required', 'numeric', 'min:0.01'],
            'reinvest_posts_per_day'     => ['required', 'integer', 'min:1'],
            'reinvest_interval_type'     => ['required', 'in:minutes,hourly,daily'],
            'reinvest_interval_value'    => ['required', 'numeric', 'min:0.01'],
            // Amount ranges
            'fake_deposit_min_amount'    => ['required', 'numeric', 'min:0.01'],
            'fake_deposit_max_amount'    => ['required', 'numeric', 'gt:fake_deposit_min_amount'],
            'fake_withdrawal_min_amount' => ['required', 'numeric', 'min:0.01'],
            'fake_withdrawal_max_amount' => ['required', 'numeric', 'gt:fake_withdrawal_min_amount'],
            'fake_reinvest_min_amount'   => ['required', 'numeric', 'min:0.01'],
            'fake_reinvest_max_amount'   => ['required', 'numeric', 'gt:fake_reinvest_min_amount'],
            'demo_currency'              => ['required', 'string', 'max:10'],
        ]);

        $keys = [
            'demo_activity_enabled', 'fake_deposit_enabled', 'fake_withdrawal_enabled', 'fake_reinvest_enabled',
            'deposit_posts_per_day', 'deposit_interval_type', 'deposit_interval_value',
            'withdrawal_posts_per_day', 'withdrawal_interval_type', 'withdrawal_interval_value',
            'reinvest_posts_per_day', 'reinvest_interval_type', 'reinvest_interval_value',
            'fake_deposit_min_amount', 'fake_deposit_max_amount',
            'fake_withdrawal_min_amount', 'fake_withdrawal_max_amount',
            'fake_reinvest_min_amount', 'fake_reinvest_max_amount',
            'demo_currency',
        ];

        foreach ($keys as $key) {
            $this->settings->set($key, (string) $request->input($key, ''));
        }

        return redirect()->route('admin.demo-activity.index')
            ->with('success', '✅ Demo activity settings saved.');
    }

    public function addFakeUser(Request $request): RedirectResponse
    {
        $request->validate([
            'grapes_id'     => ['required', 'string', 'max:50'],
            'referral_link' => ['required', 'string', 'max:300'],
        ]);

        $fakeUser = DemoFakeUser::create([
            'grapes_id'     => trim($request->grapes_id),
            'referral_link' => trim($request->referral_link),
        ]);

        $fakeUser->ensureReferralCode();

        return redirect()->route('admin.demo-activity.index')
            ->with('success', '✅ Fake user added.');
    }

    public function removeFakeUser(DemoFakeUser $fakeUser): RedirectResponse
    {
        $fakeUser->delete();

        return redirect()->route('admin.demo-activity.index')
            ->with('success', '✅ Fake user removed.');
    }

    public function generateBulkFakeUsers(Request $request): RedirectResponse
    {
        $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:500'],
        ]);

        $count       = (int) $request->input('count', 100);
        $generated   = 0;

        for ($i = 0; $i < $count; $i++) {
            $grapesId = (string) random_int(1000000000, 9999999999);
            $startCode = DemoFakeUser::generateReferralCode($grapesId);

            DemoFakeUser::create([
                'grapes_id'     => $grapesId,
                'referral_code' => $startCode,
                'referral_link' => DemoFakeUser::buildReferralLink($startCode),
            ]);
            $generated++;
        }

        return redirect()->route('admin.demo-activity.index')
            ->with('success', "✅ {$generated} fake users generated.");
    }

    public function clearAllFakeUsers(): RedirectResponse
    {
        $count = DemoFakeUser::count();
        DemoFakeUser::truncate();

        return redirect()->route('admin.demo-activity.index')
            ->with('success', "✅ Cleared {$count} fake users.");
    }

    public function syncTrxRate(): RedirectResponse
    {
        $exitCode = Artisan::call('trx:sync-rate', ['--force' => true]);
        $rate     = $this->settings->get('trx_usd_rate', '0');

        if ($exitCode !== 0) {
            return redirect()->route('admin.demo-activity.index')
                ->withErrors(['send' => 'TRX/USDT rate sync failed. Check storage/logs/laravel.log for details.']);
        }

        return redirect()->route('admin.demo-activity.index')
            ->with('success', "✅ TRX/USDT rate synced: {$rate} USDT/TRX");
    }

    public function manualDeposit(): RedirectResponse
    {
        $result = $this->demoActivity->sendFakeDeposit('manual');

        return $result['success']
            ? redirect()->route('admin.demo-activity.index')->with('success', '✅ ' . $result['message'])
            : redirect()->route('admin.demo-activity.index')->withErrors(['send' => $result['message']]);
    }

    public function manualWithdrawal(): RedirectResponse
    {
        $result = $this->demoActivity->sendFakeWithdrawal('manual');

        return $result['success']
            ? redirect()->route('admin.demo-activity.index')->with('success', '✅ ' . $result['message'])
            : redirect()->route('admin.demo-activity.index')->withErrors(['send' => $result['message']]);
    }

    public function manualReinvest(): RedirectResponse
    {
        $result = $this->demoActivity->sendFakeReinvest('manual');

        return $result['success']
            ? redirect()->route('admin.demo-activity.index')->with('success', '✅ ' . $result['message'])
            : redirect()->route('admin.demo-activity.index')->withErrors(['send' => $result['message']]);
    }

    public function resetNextSend(string $type): RedirectResponse
    {
        if (!in_array($type, ['deposit', 'withdrawal', 'reinvest'])) {
            return redirect()->route('admin.demo-activity.index')->withErrors(['send' => 'Invalid type.']);
        }

        $result = $this->demoActivity->resetTypeNextSend($type);

        return $result['success']
            ? redirect()->route('admin.demo-activity.index')
                ->with('success', '✅ ' . ucfirst($type) . ' sent now — interval timer restarted from this moment.')
            : redirect()->route('admin.demo-activity.index')
                ->withErrors(['send' => $result['message']]);
    }
}
