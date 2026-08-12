<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminPrivateMode;
use App\Models\Deposit;
use App\Models\Investment;
use App\Models\Referral;
use App\Models\User;
use App\Models\Withdrawal;
use App\Models\AdminTrustedDevice;
use App\Models\Admin;
use App\Models\BotVersion;
use App\Services\BotMigrationService;
use App\Services\OxaPayService;
use App\Services\SettingsService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

class SettingsController extends Controller
{
    public function __construct(
        private SettingsService $settings,
        private TelegramService $telegram,
        private OxaPayService $oxaPay,
    ) {}

    // ─── Bot Settings page ────────────────────────────────────────────────

    public function index(Request $request)
    {
        $currentBotVersion = app(BotMigrationService::class)->ensureCurrentVersion();
        $webhookInfo   = $this->fetchWebhookInfoForDisplay();
        $currencyCache = $this->oxaPay->getCacheInfo();
        $latestFailedDeposit = Deposit::where('payment_provider', 'oxapay')
            ->where('status', 'failed')
            ->latest()
            ->first();
        $latestOxaPayDeposit = Deposit::where('payment_provider', 'oxapay')
            ->whereNotNull('oxapay_raw_response')
            ->latest()
            ->first();

        // OxaPay API key — masked for display, never shown in full
        $rawKey         = $this->oxaPay->getMerchantApiKey() ?? '';
        $oxaKeyIsSet    = !empty($rawKey);
        $oxaKeyMasked   = $oxaKeyIsSet
            ? substr($rawKey, 0, 4) . str_repeat('*', max(0, strlen($rawKey) - 8)) . substr($rawKey, -4)
            : '';

        return view('admin.settings.index', [
            'adminTimezone'   => $this->settings->get('admin_timezone', 'UTC'),
            'botUsername'     => config('telegram.bot_username'),
            'currentBotVersion' => $currentBotVersion,
            'botVersionHistory' => BotVersion::orderByDesc('version_number')->get(),
            'tokenIsSet'      => $this->telegram->tokenIsSet(),
            'webhookInfo'     => $webhookInfo,
            'currencyCache'   => $currencyCache,
            'oxaKeyIsSet'     => $oxaKeyIsSet,
            'oxaKeyMasked'    => $oxaKeyMasked,
            'oxaPublicUrlIsSet' => !empty($this->oxaPay->getPublicUrl()),
            'latestFailedDepositError' => $latestFailedDeposit?->metadata['oxapay_error'] ?? null,
            'latestOxaPayResponseStatus' => $latestOxaPayDeposit?->oxapay_raw_response['status']
                ?? $latestOxaPayDeposit?->oxapay_raw_response['result']
                ?? null,
            // Withdrawal settings
            'wdl' => [
                'enabled'                  => $this->settings->get('withdrawals_enabled', 'active'),
                'min_withdrawal'           => $this->settings->get('minimum_withdrawal_amount', '10'),
                'fee'                      => $this->settings->get('withdrawal_fee', '2'),
                'limit_percent'            => $this->settings->get('withdrawal_limit_percent', '30'),
                'required_affiliate_count' => $this->settings->get('required_affiliate_count', '10'),
                'boost_required'           => $this->settings->get('affiliate_boost_required_earnings', '100'),
                'boost_amount'             => $this->settings->get('affiliate_boost_amount', '20'),
                'admin_telegram_id'        => $this->settings->get('withdrawal_admin_telegram_id', '5951238801'),
                'required_deposit'         => $this->settings->get('withdrawal_required_deposit', '20'),
            ],
            // Channel notification settings
            'ntf' => [
                'channel_username'    => $this->settings->get('notification_channel_username', ''),
                'deposit_enabled'     => $this->settings->get('deposit_notifications_enabled', 'yes'),
                'reinvest_enabled'    => $this->settings->get('reinvest_notifications_enabled', 'yes'),
                'withdrawal_enabled'  => $this->settings->get('withdrawal_notifications_enabled', 'yes'),
            ],
            // Daily quest settings
            'dailyQuestReward'         => $this->settings->get('daily_quest_reward_trx', '0.25'),
            // Support chat settings
            'supportAdminTelegramId'  => $this->settings->get('support_admin_telegram_id', ''),
            'supportHoursStart'       => $this->settings->get('support_hours_start', '07:00'),
            'supportHoursEnd'         => $this->settings->get('support_hours_end', '18:00'),
            'supportWorkingDays'      => $this->settings->get('support_working_days', '1,2,3,4,5'),
            'adminPrivacy' => [
                'enabled' => $this->settings->get('admin_private_mode', 'inactive') === 'active',
                'current_ip' => AdminPrivateMode::clientIp($request),
                'current_device' => $this->currentTrustedDevice($request),
                'trusted_devices' => AdminTrustedDevice::where('admin_id', (int) session('admin_id'))
                    ->latest('last_seen_at')->get(),
            ],
        ]);
    }

    public function inspectNewVersion(Request $request): JsonResponse
    {
        $validated = $request->validate(['bot_token' => ['required', 'string', 'min:20', 'max:200']]);
        try {
            return response()->json(['ok' => true] + app(BotMigrationService::class)->inspectToken($validated['bot_token']));
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Telegram could not validate that bot token.'], 422);
        }
    }

    public function activateNewVersion(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bot_token' => ['required', 'string', 'min:20', 'max:200'],
            'bot_username' => ['required', 'string', 'regex:/^[A-Za-z0-9_]+$/'],
            'admin_password' => ['required', 'string'],
            'confirmed_irreversible' => ['accepted'],
        ]);
        $admin = Admin::find((int) session('admin_id'));
        if (!$admin || !Hash::check($validated['admin_password'], $admin->password)) {
            return back()->withErrors(['new_version' => 'The admin password is incorrect.']);
        }

        try {
            $identity = app(BotMigrationService::class)->inspectToken($validated['bot_token']);
            if (strcasecmp($identity['username'], $validated['bot_username']) !== 0) {
                return back()->withErrors(['new_version' => 'Bot identity changed. Inspect the token again.']);
            }
            app(BotMigrationService::class)->activate($validated['bot_token'], $identity['username']);
            Artisan::call('config:clear');
            return back()->with('success', 'New bot version activated successfully.');
        } catch (\Throwable $e) {
            Log::error('Bot version activation failed', ['error_type' => get_class($e)]);
            return back()->withErrors(['new_version' => 'The version was not activated. No token details were stored or displayed.']);
        }
    }

    public function updateAdminPrivacyMode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'admin_private_mode' => ['required', 'in:active,inactive'],
        ]);

        if ($validated['admin_private_mode'] === 'active' && !$this->currentTrustedDevice($request)) {
            return $this->settingsRedirect()->withErrors([
                'admin_private_mode' => 'Add this device before enabling private mode.',
            ]);
        }

        $this->settings->set('admin_private_mode', $validated['admin_private_mode']);

        return $this->settingsRedirect()->with(
            'success_privacy',
            $validated['admin_private_mode'] === 'active'
                ? 'Admin private mode enabled.'
                : 'Admin private mode disabled.'
        );
    }

    public function addAdminPrivacyDevice(Request $request): RedirectResponse
    {
        $token = Str::random(80);
        AdminTrustedDevice::create([
            'admin_id' => (int) session('admin_id'),
            'token_hash' => hash('sha256', $token),
            'ip_address' => AdminPrivateMode::clientIp($request),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'last_seen_at' => now(),
        ]);

        return $this->settingsRedirect()
            ->with('success_privacy', 'This device is now trusted.')
            ->withCookie(cookie(
                AdminPrivateMode::DEVICE_COOKIE,
                $token,
                60 * 24 * 365 * 5,
                '/',
                null,
                true,
                true,
                false,
                'strict'
            ));
    }

    public function removeAdminPrivacyDevice(Request $request, AdminTrustedDevice $device): RedirectResponse
    {
        abort_unless($device->admin_id === (int) session('admin_id'), 404);
        $current = $this->currentTrustedDevice($request);
        if ($current?->is($device) && $this->settings->get('admin_private_mode', 'inactive') === 'active') {
            return $this->settingsRedirect()->withErrors([
                'admin_private_device' => 'Turn off private mode before removing this device.',
            ]);
        }

        $isCurrent = $current?->is($device) ?? false;
        $device->delete();

        $response = $this->settingsRedirect()->with('success_privacy', 'Trusted device removed.');
        return $isCurrent ? $response->withoutCookie(AdminPrivateMode::DEVICE_COOKIE) : $response;
    }

    private function currentTrustedDevice(Request $request): ?AdminTrustedDevice
    {
        $token = trim((string) $request->cookie(AdminPrivateMode::DEVICE_COOKIE, ''));
        if ($token === '') return null;

        return AdminTrustedDevice::where('admin_id', (int) session('admin_id'))
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }

    // ─── Support Chat settings ────────────────────────────────────────────

    public function updateSupportAdmin(Request $request): RedirectResponse
    {
        $request->validate([
            'support_admin_telegram_id' => 'required|string|max:50',
            'support_hours_start'       => 'required|date_format:H:i',
            'support_hours_end'         => 'required|date_format:H:i',
            'support_working_days'      => 'required|array|min:1',
            'support_working_days.*'    => 'integer|between:1,7',
        ]);

        $this->settings->set('support_admin_telegram_id', trim($request->support_admin_telegram_id));
        $this->settings->set('support_hours_start', $request->support_hours_start);
        $this->settings->set('support_hours_end',   $request->support_hours_end);
        $this->settings->set('support_working_days', implode(',', $request->support_working_days));

        return redirect()->route('admin.settings.index')->with('success_support', 'Support settings updated.');
    }

    // ─── Daily Quest settings ─────────────────────────────────────────────

    public function updateDailyQuest(Request $request): RedirectResponse
    {
        $request->validate([
            'daily_quest_reward_trx' => 'required|numeric|min:0',
        ]);
        $this->settings->set('daily_quest_reward_trx', (string) $request->daily_quest_reward_trx);
        return redirect()->route('admin.settings.index')->with('success_quest', 'Daily quest reward updated.');
    }

    // ─── Withdrawal settings ──────────────────────────────────────────────

    public function updateWithdrawal(Request $request): RedirectResponse
    {
        $request->validate([
            'withdrawals_enabled'              => ['required', 'in:active,inactive'],
            'minimum_withdrawal_amount'        => ['required', 'numeric', 'min:0'],
            'withdrawal_fee'                   => ['required', 'numeric', 'min:0'],
            'withdrawal_limit_percent'         => ['required', 'numeric', 'min:0'],
            'required_affiliate_count'         => ['required', 'integer', 'min:0'],
            'affiliate_boost_required_earnings' => ['required', 'numeric', 'min:0'],
            'affiliate_boost_amount'           => ['required', 'numeric', 'min:0'],
            'withdrawal_admin_telegram_id'     => ['required', 'string', 'max:50'],
            'withdrawal_required_deposit'      => ['required', 'numeric', 'min:0'],
        ]);

        $keys = [
            'withdrawals_enabled',
            'minimum_withdrawal_amount',
            'withdrawal_fee',
            'withdrawal_limit_percent',
            'required_affiliate_count',
            'affiliate_boost_required_earnings',
            'affiliate_boost_amount',
            'withdrawal_admin_telegram_id',
            'withdrawal_required_deposit',
        ];

        foreach ($keys as $key) {
            $this->settings->set($key, $request->input($key));
        }

        return redirect()->route('admin.settings.index')
            ->with('success', '✅ Withdrawal settings saved.');
    }

    // ─── Channel Notification Settings ───────────────────────────────────

    public function updateNotification(Request $request): RedirectResponse
    {
        $request->validate([
            'notification_channel_username'   => ['nullable', 'string', 'max:100'],
            'deposit_notifications_enabled'   => ['required', 'in:yes,no'],
            'reinvest_notifications_enabled'  => ['required', 'in:yes,no'],
            'withdrawal_notifications_enabled' => ['required', 'in:yes,no'],
        ]);

        $this->settings->set('notification_channel_username', trim((string) $request->input('notification_channel_username', '')));
        $this->settings->set('deposit_notifications_enabled', $request->deposit_notifications_enabled);
        $this->settings->set('reinvest_notifications_enabled', $request->reinvest_notifications_enabled);
        $this->settings->set('withdrawal_notifications_enabled', $request->withdrawal_notifications_enabled);

        return redirect()->route('admin.settings.index')
            ->with('success', '✅ Notification settings saved.');
    }

    public function testNotification(Request $request): RedirectResponse
    {
        $channel = trim((string) $this->settings->get('notification_channel_username', ''));

        if ($channel === '') {
            return redirect()->route('admin.settings.index')
                ->withErrors(['notification' => 'No channel configured. Set a channel username first.']);
        }

        try {
            $result = $this->telegram->sendMessage(
                $channel,
                "🍇 <b>Test Notification</b>\n\nGrapes Finance notification system is working correctly.\n\n✅ Channel: {$channel}"
            );

            if (empty($result['ok'])) {
                $desc = $result['description'] ?? 'Unknown error. Make sure the bot is an admin in the channel.';
                return redirect()->route('admin.settings.index')
                    ->withErrors(['notification' => "Test failed: {$desc}"]);
            }

            return redirect()->route('admin.settings.index')
                ->with('success', "✅ Test notification sent to {$channel}.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.settings.index')
                ->withErrors(['notification' => 'Test failed: ' . $e->getMessage()]);
        }
    }

    // ─── OxaPay API Key ───────────────────────────────────────────────────

    public function updateOxaPayKey(Request $request): RedirectResponse
    {
        $request->validate([
            'oxapay_merchant_api_key' => ['required', 'string', 'min:8', 'max:200'],
        ]);

        $this->settings->set('oxapay_merchant_api_key', trim($request->oxapay_merchant_api_key));

        return redirect()->route('admin.settings.index')
            ->with('success', '✅ OxaPay Merchant API Key saved successfully.');
    }

    // ─── Sync OxaPay currencies ───────────────────────────────────────────

    public function syncCurrencies(): RedirectResponse
    {
        try {
            $symbols = $this->oxaPay->getActiveCurrencySymbols(fresh: true);

            if (empty($symbols)) {
                return redirect()->route('admin.settings.index')
                    ->withErrors(['currencies' => 'OxaPay returned an empty list. Check logs for details.']);
            }

            $preferred = ['TRX', 'BTC', 'DOGE', 'LTC', 'DASH', 'BCH', 'XRP', 'BNB', 'TON', 'RVN', 'ZEC', 'USDT', 'ETH', 'POL', 'SHIB', 'SOL', 'XMR'];
            $visible   = array_filter($preferred, fn($c) => in_array($c, $symbols));
            $hidden    = array_diff($preferred, $visible);

            $msg = '✅ Synced ' . count($symbols) . ' currencies from OxaPay. '
                 . 'Deposit menu shows: ' . implode(', ', $visible);

            if (!empty($hidden)) {
                $msg .= '. Hidden (unsupported): ' . implode(', ', $hidden);
            }

            return redirect()->route('admin.settings.index')->with('success', $msg);

        } catch (\Throwable $e) {
            Log::error('Admin syncCurrencies error', ['error' => $e->getMessage()]);
            return redirect()->route('admin.settings.index')
                ->withErrors(['currencies' => 'Sync failed: ' . $e->getMessage()]);
        }
    }

    // ─── Register Webhook (one-click via browser URL) ─────────────────────

    public function registerWebhook(): RedirectResponse
    {
        $publicUrl = trim((string) config('app.url', ''));

        if (empty($publicUrl)) {
            return redirect()->route('admin.settings.index')
                ->withErrors(['webhook' => 'APP_URL is not configured.']);
        }

        $webhookUrl = rtrim($publicUrl, '/') . '/webhook/telegram';
        $secret     = config('telegram.webhook_secret', '');
        $result     = $this->telegram->setWebhook($webhookUrl, $secret);

        if ($result['ok'] ?? false) {
            $info = $this->fetchWebhookInfoForDisplay();
            $this->storeWebhookInfo($info);
            return redirect()->route('admin.settings.index')
                ->with('success', 'Webhook registered successfully.');
        }

        return redirect()->route('admin.settings.index')
            ->withErrors(['webhook' => $this->telegramErrorMessage($result)]);
    }

    // ─── Set Webhook ──────────────────────────────────────────────────────

    public function setWebhook(Request $request): RedirectResponse|JsonResponse
    {
        $appUrl = rtrim(trim((string) config('app.url', '')), '/');
        if ($appUrl === '' || !str_starts_with($appUrl, 'https://')) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => 'APP_URL must be configured with HTTPS.'], 422)
                : $this->settingsRedirect()->withErrors(['webhook' => 'APP_URL must be configured with HTTPS.']);
        }
        $webhookUrl = $appUrl . '/webhook/telegram';

        try {
            // Store as a separate setting — never overwrite APP_URL (that would
            // break route() generation and cause "Failed to fetch" on the next load)
            // Call Telegram API
            $secret = config('telegram.webhook_secret', '');
            $result = $this->telegram->setWebhook($webhookUrl, $secret);

            Log::info('setWebhook result', ['result' => $result, 'url' => $webhookUrl]);

            if ($result['ok'] ?? false) {
                $info = $this->fetchWebhookInfoForDisplay();
                $this->storeWebhookInfo($info);

                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => true,
                        'message' => 'Webhook set successfully.',
                        'webhook_url' => $webhookUrl,
                        'webhook_info' => $info,
                    ]);
                }

                return $this->settingsRedirect()
                    ->with('success', 'Webhook registered successfully.');
            }

            $info = $this->fetchWebhookInfoForDisplay();
            $desc = $this->telegramErrorMessage($result, $info);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $desc,
                    'webhook_url' => $webhookUrl,
                    'webhook_info' => $info,
                ], 422);
            }

            return $this->settingsRedirect()
                ->with('webhook_url_saved', true)
                ->withErrors(['webhook' => $desc]);

        } catch (\Throwable $e) {
            Log::error('setWebhook controller error', [
                'message' => $e->getMessage(),
                'url'   => $webhookUrl,
                'class' => get_class($e),
                'trace' => $e->getTraceAsString(),
            ]);

            $message = $e->getMessage();

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $message,
                ], 500);
            }

            return $this->settingsRedirect()
                ->withErrors(['webhook' => $message]);
        }
    }

    // ─── Check Webhook Info ───────────────────────────────────────────────

    public function checkWebhook(Request $request): RedirectResponse|JsonResponse
    {
        try {
            $result = $this->telegram->getWebhookInfo();

            Log::info('getWebhookInfo', ['result' => $result]);

            if (!($result['ok'] ?? false)) {
                $desc = $this->telegramErrorMessage($result);

                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => false,
                        'message' => $desc,
                        'webhook_info' => $this->emptyWebhookInfo(),
                    ], 422);
                }

                return $this->settingsRedirect()
                    ->withErrors(['webhook_info' => $desc]);
            }

            $info = $this->formatWebhookInfo($result['result'] ?? []);
            $this->storeWebhookInfo($info);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => 'Webhook info loaded.',
                    'webhook_info' => $info,
                ]);
            }

            return $this->settingsRedirect();

        } catch (\Throwable $e) {
            Log::error('checkWebhook error', [
                'message' => $e->getMessage(),
                'class' => get_class($e),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage(),
                    'webhook_info' => $this->emptyWebhookInfo(),
                ], 500);
            }

            return $this->settingsRedirect()
                ->withErrors(['webhook_info' => $e->getMessage()]);
        }
    }

    public function deleteWebhook(Request $request): RedirectResponse|JsonResponse
    {
        try {
            $result = $this->telegram->deleteWebhook();

            Log::info('deleteWebhook result', ['result' => $result]);

            $info = $this->fetchWebhookInfoForDisplay();
            $this->storeWebhookInfo($info);

            if ($result['ok'] ?? false) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => true,
                        'message' => 'Webhook deleted successfully.',
                        'webhook_info' => $info,
                    ]);
                }

                return $this->settingsRedirect()
                    ->with('success', 'Webhook deleted successfully.');
            }

            $desc = $this->telegramErrorMessage($result, $info);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $desc,
                    'webhook_info' => $info,
                ], 422);
            }

            return $this->settingsRedirect()
                ->withErrors(['webhook_info' => $desc]);
        } catch (\Throwable $e) {
            Log::error('deleteWebhook error', [
                'message' => $e->getMessage(),
                'class' => get_class($e),
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage(),
                    'webhook_info' => $this->emptyWebhookInfo(),
                ], 500);
            }

            return $this->settingsRedirect()
                ->withErrors(['webhook_info' => $e->getMessage()]);
        }
    }

    // ─── Admin Timezone ───────────────────────────────────────────────────

    public function updateTimezone(Request $request): RedirectResponse
    {
        $request->validate([
            'admin_timezone' => ['required', 'string', 'timezone'],
        ]);

        $this->settings->set('admin_timezone', $request->admin_timezone);

        return redirect()->route('admin.settings.index')
            ->with('success', '✅ Admin timezone updated to: ' . $request->admin_timezone);
    }

    // ─── Update Bot Token ─────────────────────────────────────────────────

    public function updateBotToken(Request $request): RedirectResponse
    {
        $request->validate([
            'bot_token' => 'required|string|min:20|max:200',
        ]);

        try {
            $this->writeEnv('TELEGRAM_BOT_TOKEN', $request->bot_token);
            return redirect()->route('admin.settings.index')
                ->with('success', '✅ Bot token updated. Never shown — stored securely in .env.');
        } catch (\Throwable $e) {
            Log::error('updateBotToken error: ' . $e->getMessage());
            return redirect()->route('admin.settings.index')
                ->withErrors(['bot_token' => 'Failed to save bot token. Check file permissions on .env.']);
        }
    }

    // ─── Update Bot Username ──────────────────────────────────────────────

    public function updateBotUsername(Request $request): RedirectResponse
    {
        $request->validate([
            'bot_username' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_]+$/'],
        ]);

        try {
            $username = ltrim($request->bot_username, '@');
            $this->writeEnv('TELEGRAM_BOT_USERNAME', $username);
            return redirect()->route('admin.settings.index')
                ->with('success', "✅ Bot username updated to: @{$username}");
        } catch (\Throwable $e) {
            Log::error('updateBotUsername error: ' . $e->getMessage());
            return redirect()->route('admin.settings.index')
                ->withErrors(['bot_username' => 'Failed to save bot username.']);
        }
    }

    // ─── Referral ─────────────────────────────────────────────────────────

    public function referral()
    {
        $settings = [
            'referral_level_1_percent'          => $this->settings->get('referral_level_1_percent', '5'),
            'referral_level_2_percent'          => $this->settings->get('referral_level_2_percent', '3'),
            'referral_level_3_percent'          => $this->settings->get('referral_level_3_percent', '2'),
            'referral_level_4_percent'          => $this->settings->get('referral_level_4_percent', '1'),
            'referral_level_5_percent'          => $this->settings->get('referral_level_5_percent', '0.5'),
            'referral_instant_bonus_level_1'    => $this->settings->get('referral_instant_bonus_level_1', '0.1'),
            'referral_instant_bonus_level_2'    => $this->settings->get('referral_instant_bonus_level_2', '0.01'),
            'referral_instant_bonus_level_3'    => $this->settings->get('referral_instant_bonus_level_3', '0.005'),
            'referral_instant_bonus_level_4'    => $this->settings->get('referral_instant_bonus_level_4', '0.001'),
            'referral_instant_bonus_level_5'    => $this->settings->get('referral_instant_bonus_level_5', '0.001'),
            'referral_status'                   => $this->settings->get('referral_status', 'active'),
            'referral_commission_on_deposit'    => $this->settings->get('referral_commission_on_deposit', 'no'),
        ];

        return view('admin.settings.referral', compact('settings'));
    }

    public function updateReferral(Request $request): RedirectResponse
    {
        $request->validate([
            'referral_level_1_percent'       => 'required|numeric|min:0|max:100',
            'referral_level_2_percent'       => 'required|numeric|min:0|max:100',
            'referral_level_3_percent'       => 'required|numeric|min:0|max:100',
            'referral_level_4_percent'       => 'required|numeric|min:0|max:100',
            'referral_level_5_percent'       => 'required|numeric|min:0|max:100',
            'referral_instant_bonus_level_1' => 'required|numeric|min:0',
            'referral_instant_bonus_level_2' => 'required|numeric|min:0',
            'referral_instant_bonus_level_3' => 'required|numeric|min:0',
            'referral_instant_bonus_level_4' => 'required|numeric|min:0',
            'referral_instant_bonus_level_5' => 'required|numeric|min:0',
            'referral_status'                => 'required|in:active,inactive',
            'referral_commission_on_deposit' => 'required|in:yes,no',
        ]);

        foreach ($request->only([
            'referral_level_1_percent',
            'referral_level_2_percent',
            'referral_level_3_percent',
            'referral_level_4_percent',
            'referral_level_5_percent',
            'referral_instant_bonus_level_1',
            'referral_instant_bonus_level_2',
            'referral_instant_bonus_level_3',
            'referral_instant_bonus_level_4',
            'referral_instant_bonus_level_5',
            'referral_status',
            'referral_commission_on_deposit',
        ]) as $key => $value) {
            $this->settings->set($key, $value);
        }

        return redirect()->route('admin.settings.referral')
            ->with('success', 'Referral settings updated.');
    }

    // ─── Referral Overview ───────────────────────────────────────────────

    public function referralOverview(Request $request)
    {
        $search = trim($request->input('search', ''));

        $totalWithReferrer    = User::whereNotNull('referral_parent_id')->count();
        $totalReferralRecords = Referral::count();
        $referralStatus       = $this->settings->get('referral_status', 'active');
        $commissionOnDeposit  = $this->settings->get('referral_commission_on_deposit', 'no');
        $instantBonus         = (float) $this->settings->get('referral_instant_bonus_level_1', '0');

        $topReferrers = User::withCount('referrals')
            ->having('referrals_count', '>', 0)
            ->orderByDesc('referrals_count')
            ->limit(10)
            ->get();

        $users = null;
        if ($search !== '') {
            $users = User::where('username', 'like', "%{$search}%")
                ->orWhere('first_name', 'like', "%{$search}%")
                ->orWhere('telegram_id', 'like', "%{$search}%")
                ->orWhere('referral_code', 'like', "%{$search}%")
                ->with('referralParent')
                ->withCount('referrals')
                ->orderBy('first_name')
                ->limit(30)
                ->get();
        }

        return view('admin.referrals.index', compact(
            'totalWithReferrer',
            'totalReferralRecords',
            'topReferrers',
            'referralStatus',
            'commissionOnDeposit',
            'instantBonus',
            'users',
            'search'
        ));
    }

    // ─── Messages ─────────────────────────────────────────────────────────

    public function messages()
    {
        return view('admin.settings.messages', [
            'adminMessage'    => $this->settings->get('admin_message', ''),
            'featuredContent' => $this->settings->get('featured_content', ''),
            'welcomeImageUrl' => $this->settings->get('welcome_image_url', ''),
            'welcomeMessage'  => $this->settings->get('welcome_message', ''),
        ]);
    }

    public function updateMessages(Request $request): RedirectResponse
    {
        $request->validate([
            'admin_message'     => 'required|string',
            'featured_content'  => 'required|string',
            'welcome_image_url' => 'nullable|url|max:500',
            'welcome_message'   => 'nullable|string',
        ]);

        $this->settings->set('admin_message',     $request->admin_message);
        $this->settings->set('featured_content',  $request->featured_content);
        $this->settings->set('welcome_image_url', $request->welcome_image_url ?? '');
        $this->settings->set('welcome_message',   $request->welcome_message ?? '');

        return redirect()->route('admin.settings.messages')
            ->with('success', 'Messages updated.');
    }

    // ─── Platform Stats ───────────────────────────────────────────────────

    public function platformStats()
    {
        return view('admin.settings.platform-stats', [
            'mode'             => $this->settings->get('stats_mode', 'real'),
            'manualUsers'      => $this->settings->get('stats_manual_users', '0'),
            'manualDeposited'  => $this->settings->get('stats_manual_deposited', '0'),
            'manualWithdrawn'  => $this->settings->get('stats_manual_withdrawn', '0'),
            'realUsers'        => User::count(),
            'realDeposited'    => (float) Deposit::where('status', 'success')->sum('amount'),
            'realWithdrawn'    => (float) Withdrawal::where('status', 'approved')->sum('amount'),
        ]);
    }

    public function updatePlatformStats(Request $request): RedirectResponse
    {
        $request->validate([
            'stats_mode'             => ['required', 'in:real,manual,combined'],
            'stats_manual_users'     => ['required', 'integer', 'min:0'],
            'stats_manual_deposited' => ['required', 'numeric', 'min:0'],
            'stats_manual_withdrawn' => ['required', 'numeric', 'min:0'],
        ]);

        $this->settings->set('stats_mode',             $request->stats_mode);
        $this->settings->set('stats_manual_users',     $request->stats_manual_users);
        $this->settings->set('stats_manual_deposited', $request->stats_manual_deposited);
        $this->settings->set('stats_manual_withdrawn', $request->stats_manual_withdrawn);

        return redirect()->route('admin.settings.platform-stats')
            ->with('success', '✅ Platform stats settings saved.');
    }

    // ─── Affiliated Bots ──────────────────────────────────────────────────

    public function affiliatedBots()
    {
        $bots        = json_decode($this->settings->get('affiliated_bots_json', '[]'), true) ?: [];
        $moreButtons = json_decode($this->settings->get('affiliated_bots_more_buttons_json', '[]'), true) ?: [];

        return view('admin.settings.affiliated-bots', [
            'title'       => $this->settings->get('affiliated_bots_title', 'Explore Our Affiliated Bots'),
            'titleUrl'    => $this->settings->get('affiliated_bots_title_url', ''),
            'description' => $this->settings->get('affiliated_bots_description', 'Join now to start enjoying the perks and rewards from our premium partners!'),
            'footer'      => $this->settings->get('affiliated_bots_footer', ''),
            'bots'        => $bots,
            'moreButtons' => $moreButtons,
        ]);
    }

    public function updateAffiliatedBots(Request $request): RedirectResponse
    {
        $request->validate([
            'title'                => ['required', 'string', 'max:200'],
            'title_url'            => ['nullable', 'url', 'max:500'],
            'description'          => ['required', 'string', 'max:500'],
            'footer'               => ['nullable', 'string', 'max:500'],
            'bots'                 => ['nullable', 'array'],
            'bots.*.name'          => ['required_with:bots', 'string', 'max:200'],
            'bots.*.username'      => ['required_with:bots', 'string', 'max:100'],
            'bots.*.url'           => ['nullable', 'url', 'max:500'],
            'more_buttons'         => ['nullable', 'array'],
            'more_buttons.*.label' => ['required_with:more_buttons', 'string', 'max:100'],
            'more_buttons.*.count' => ['nullable', 'integer', 'min:0'],
            'more_buttons.*.url'   => ['required_with:more_buttons', 'url', 'max:500'],
        ]);

        $bots = [];
        foreach ($request->input('bots', []) as $bot) {
            if (!empty($bot['name']) && !empty($bot['username'])) {
                $bots[] = [
                    'name'     => trim($bot['name']),
                    'username' => ltrim(trim($bot['username']), '@'),
                    'url'      => trim($bot['url'] ?? ''),
                ];
            }
        }

        $moreButtons = [];
        foreach ($request->input('more_buttons', []) as $btn) {
            if (!empty($btn['label']) && !empty($btn['url'])) {
                $moreButtons[] = [
                    'label' => trim($btn['label']),
                    'count' => (int) ($btn['count'] ?? 0),
                    'url'   => trim($btn['url']),
                ];
            }
        }

        $this->settings->set('affiliated_bots_title',             $request->title);
        $this->settings->set('affiliated_bots_title_url',         $request->input('title_url', ''));
        $this->settings->set('affiliated_bots_description',       $request->description);
        $this->settings->set('affiliated_bots_footer',            $request->input('footer', ''));
        $this->settings->set('affiliated_bots_json',              json_encode($bots));
        $this->settings->set('affiliated_bots_more_buttons_json', json_encode($moreButtons));

        return redirect()->route('admin.settings.affiliated-bots')
            ->with('success', '✅ Affiliated bots saved.');
    }

    // ─── .env writer ─────────────────────────────────────────────────────

    private function writeEnv(string $key, string $value): void
    {
        $envPath    = base_path('.env');
        $envContent = file_get_contents($envPath);

        if ($envContent === false) {
            throw new \RuntimeException("Could not read .env file at: {$envPath}");
        }

        // Wrap in double-quotes only if value contains spaces
        $safeValue = str_contains($value, ' ') ? "\"{$value}\"" : $value;

        // Match KEY=anything (with or without quotes) at start of line
        $pattern = '/^' . preg_quote($key, '/') . '=.*/m';

        if (preg_match($pattern, $envContent)) {
            $envContent = preg_replace($pattern, "{$key}={$safeValue}", $envContent);
        } else {
            $envContent .= "\n{$key}={$safeValue}";
        }

        $written = file_put_contents($envPath, $envContent);

        if ($written === false) {
            throw new \RuntimeException("Could not write .env file. Check write permissions on: {$envPath}");
        }

        Log::info("Admin wrote .env key: {$key}");
    }

    private function settingsRedirect(): RedirectResponse
    {
        return redirect('/admin/settings');
    }

    private function flashWebhookInfo(): void
    {
        $this->storeWebhookInfo($this->fetchWebhookInfoForDisplay());
    }

    private function fetchWebhookInfoForDisplay(): array
    {
        if (!$this->telegram->tokenIsSet()) {
            return array_merge($this->emptyWebhookInfo(), [
                'status' => 'Token missing',
                'api_ok' => false,
                'api_description' => 'Bot token is not configured.',
            ]);
        }

        $result = $this->telegram->getWebhookInfo();
        Log::info('getWebhookInfo for settings display', ['result' => $result]);

        if (!($result['ok'] ?? false)) {
            return array_merge($this->emptyWebhookInfo(), [
                'status' => 'API error',
                'api_ok' => false,
                'api_description' => $this->telegramErrorMessage($result),
            ]);
        }

        return $this->formatWebhookInfo($result['result'] ?? []);
    }

    private function storeWebhookInfo(array $info): void
    {
        session([
            'webhook_info' => $info,
        ]);
    }

    private function formatWebhookInfo(array $info): array
    {
        $url = $info['url'] ?? '';

        return [
            'url'                  => $url !== '' ? $url : '(none)',
            'status'               => $url !== '' ? 'Set' : 'Not set',
            'pending_update_count' => $info['pending_update_count'] ?? 0,
            'last_error_message'   => $info['last_error_message'] ?? null,
            'last_error_date'      => isset($info['last_error_date'])
                ? date('Y-m-d H:i:s', $info['last_error_date'])
                : null,
            'max_connections'      => $info['max_connections'] ?? null,
            'api_ok'               => true,
            'api_description'      => null,
        ];
    }

    private function emptyWebhookInfo(): array
    {
        return [
            'url' => '(none)',
            'status' => 'Unknown',
            'pending_update_count' => 0,
            'last_error_message' => null,
            'last_error_date' => null,
            'max_connections' => null,
            'api_ok' => false,
            'api_description' => null,
        ];
    }

    private function telegramErrorMessage(?array $result, ?array $webhookInfo = null): string
    {
        $description = $result['description'] ?? '';

        if (str_contains(strtolower($description), 'not found') || str_contains(strtolower($description), 'unauthorized')) {
            return 'Invalid bot token.';
        }

        if ($description !== '') {
            return $description;
        }

        $lastError = $webhookInfo['last_error_message'] ?? null;
        if ($lastError) {
            return $lastError;
        }

        return 'No response from Telegram API. Check storage/logs/laravel.log.';
    }
}
