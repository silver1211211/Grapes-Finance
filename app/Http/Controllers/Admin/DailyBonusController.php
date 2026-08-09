<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DailyBonusController extends Controller
{
    public function __construct(private SettingsService $settings) {}

    public function index()
    {
        $cfg = [
            'enabled'              => $this->settings->get('daily_bonus_enabled', 'active'),
            'min_trx'              => $this->settings->get('daily_bonus_min_trx', '0.0001'),
            'max_trx'              => $this->settings->get('daily_bonus_max_trx', '0.3'),
            'cooldown_hours'       => $this->settings->get('daily_bonus_cooldown_hours', '24'),
            'sponsor_name'         => $this->settings->get('daily_bonus_sponsor_name', ''),
            'referral_reward_text' => $this->settings->get('daily_bonus_referral_reward_text', '0.1TRX'),
        ];

        return view('admin.daily-bonus.index', compact('cfg'));
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'daily_bonus_enabled'              => ['required', 'in:active,inactive'],
            'daily_bonus_min_trx'              => ['required', 'numeric', 'min:0.00000001'],
            'daily_bonus_max_trx'              => ['required', 'numeric', 'gt:daily_bonus_min_trx'],
            'daily_bonus_cooldown_hours'       => ['required', 'integer', 'min:1', 'max:168'],
            'daily_bonus_sponsor_name'         => ['nullable', 'string', 'max:300'],
            'daily_bonus_referral_reward_text' => ['required', 'string', 'max:50'],
        ]);

        $keys = [
            'daily_bonus_enabled',
            'daily_bonus_min_trx',
            'daily_bonus_max_trx',
            'daily_bonus_cooldown_hours',
            'daily_bonus_sponsor_name',
            'daily_bonus_referral_reward_text',
        ];

        foreach ($keys as $key) {
            $this->settings->set($key, (string) ($request->input($key, '')));
        }

        return redirect()->route('admin.daily-bonus.index')
            ->with('success', '✅ Daily bonus settings saved.');
    }
}
