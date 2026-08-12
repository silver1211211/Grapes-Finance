<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Bot\WebhookController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\Admin\DepositController as AdminDepositController;
use App\Http\Controllers\Admin\WithdrawalController as AdminWithdrawalController;
use App\Http\Controllers\Admin\InvestmentController as AdminInvestmentController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\DemoActivityController as AdminDemoActivityController;
use App\Http\Controllers\Bot\OxaPayWebhookController;
use App\Http\Controllers\Bot\LegacyBotWebhookController;
use App\Http\Controllers\Admin\SupportController as AdminSupportController;
use App\Http\Controllers\Admin\RedPacketController as AdminRedPacketController;
use App\Http\Controllers\Admin\DailyBonusController as AdminDailyBonusController;
use App\Http\Controllers\Admin\TreasuryController as AdminTreasuryController;

// Telegram webhook (CSRF exempt)
Route::post('/webhook/telegram', [WebhookController::class, 'handle'])->name('webhook.telegram');
Route::post('/webhook/telegram/version/{key}', [LegacyBotWebhookController::class, 'handle'])
    ->where('key', '[A-Za-z0-9]{64}')->name('webhook.telegram.legacy');

// Red packet click tracking — signature validated; credits via background job after 5s
Route::get('/track/art/{task}/{user}', [\App\Http\Controllers\TrackClickController::class, 'claimAdminTask'])
    ->name('track.art.claim')
    ->middleware('signed');

// OxaPay payment callback webhook (CSRF exempt)
Route::post('/webhook/oxapay', [OxaPayWebhookController::class, 'handle'])->name('webhook.oxapay');

// Admin auth
Route::prefix('admin')->name('admin.')->middleware('admin.private')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.post');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    // Protected admin routes
    Route::middleware('admin.auth')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // Users
        Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::post('users/{user}/add-balance', [AdminUserController::class, 'addBalance'])->name('users.add-balance');
        Route::post('users/{user}/remove-balance', [AdminUserController::class, 'removeBalance'])->name('users.remove-balance');
        Route::post('users/{user}/increase-limit', [AdminUserController::class, 'increaseWithdrawalLimit'])->name('users.increase-limit');
        Route::post('users/{user}/record-deposit', [AdminUserController::class, 'recordDeposit'])->name('users.record-deposit');
        Route::post('users/{user}/toggle-premium', [AdminUserController::class, 'togglePremium'])->name('users.toggle-premium');
        Route::post('users/{user}/ban', [AdminUserController::class, 'ban'])->name('users.ban');
        Route::post('users/{user}/unban', [AdminUserController::class, 'unban'])->name('users.unban');
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

        // Transactions
        Route::get('transactions', [AdminTransactionController::class, 'index'])->name('transactions.index');

        // Deposits
        Route::get('deposits', [AdminDepositController::class, 'index'])->name('deposits.index');

        // Withdrawals
        Route::get('withdrawals', [AdminWithdrawalController::class, 'index'])->name('withdrawals.index');
        Route::post('withdrawals/{withdrawal}/approve', [AdminWithdrawalController::class, 'approve'])->name('withdrawals.approve');
        Route::post('withdrawals/{withdrawal}/reject', [AdminWithdrawalController::class, 'reject'])->name('withdrawals.reject');
        Route::post('withdrawals/batch/payout', [AdminWithdrawalController::class, 'batch'])->name('withdrawals.batch');
        Route::post('withdrawals/statuses', [AdminWithdrawalController::class, 'statuses'])->name('withdrawals.statuses');
        Route::get('treasury', [AdminTreasuryController::class, 'index'])->name('treasury.index');
        Route::get('treasury/status', [AdminTreasuryController::class, 'status'])->name('treasury.status');

        // Investments
        Route::get('investments', [AdminInvestmentController::class, 'index'])->name('investments.index');

        // Settings — Bot config
        Route::get('settings',                   [AdminSettingsController::class, 'index'])->name('settings.index');
        Route::get('settings/register-webhook',  [AdminSettingsController::class, 'registerWebhook'])->name('settings.register-webhook');
        Route::post('settings/set-webhook',      [AdminSettingsController::class, 'setWebhook'])->name('settings.set-webhook');
        Route::post('settings/check-webhook',    [AdminSettingsController::class, 'checkWebhook'])->name('settings.check-webhook');
        Route::post('settings/delete-webhook',   [AdminSettingsController::class, 'deleteWebhook'])->name('settings.delete-webhook');
        Route::post('settings/bot-token',        [AdminSettingsController::class, 'updateBotToken'])->name('settings.bot-token');
        Route::post('settings/new-version/inspect', [AdminSettingsController::class, 'inspectNewVersion'])->name('settings.new-version.inspect');
        Route::post('settings/new-version/activate', [AdminSettingsController::class, 'activateNewVersion'])->name('settings.new-version.activate');
        Route::post('settings/timezone',         [AdminSettingsController::class, 'updateTimezone'])->name('settings.timezone');
        Route::post('settings/bot-username',     [AdminSettingsController::class, 'updateBotUsername'])->name('settings.bot-username');
        Route::post('settings/sync-currencies',  [AdminSettingsController::class, 'syncCurrencies'])->name('settings.sync-currencies');
        Route::post('settings/oxapay-key',       [AdminSettingsController::class, 'updateOxaPayKey'])->name('settings.oxapay-key');
        // Settings — Referral
        Route::get('settings/referral',  [AdminSettingsController::class, 'referral'])->name('settings.referral');
        Route::post('settings/referral', [AdminSettingsController::class, 'updateReferral'])->name('settings.referral.update');
        // Referral Overview
        Route::get('referrals', [AdminSettingsController::class, 'referralOverview'])->name('referrals.index');
        // Settings — Messages
        Route::get('settings/messages',  [AdminSettingsController::class, 'messages'])->name('settings.messages');
        Route::post('settings/messages', [AdminSettingsController::class, 'updateMessages'])->name('settings.messages.update');
        // Settings — Withdrawal
        Route::post('settings/withdrawal', [AdminSettingsController::class, 'updateWithdrawal'])->name('settings.withdrawal.update');
        // Settings — Daily Quest
        Route::post('settings/daily-quest', [AdminSettingsController::class, 'updateDailyQuest'])->name('settings.daily-quest');
        // Settings — Support Admin
        Route::post('settings/support-admin', [AdminSettingsController::class, 'updateSupportAdmin'])->name('settings.support-admin');
        // Settings — Channel Notifications
        Route::post('settings/notification', [AdminSettingsController::class, 'updateNotification'])->name('settings.notification.update');
        Route::post('settings/test-notification', [AdminSettingsController::class, 'testNotification'])->name('settings.notification.test');
        // Settings — Admin privacy
        Route::post('settings/admin-privacy/mode', [AdminSettingsController::class, 'updateAdminPrivacyMode'])->name('settings.admin-privacy.mode');
        Route::post('settings/admin-privacy/device', [AdminSettingsController::class, 'addAdminPrivacyDevice'])->name('settings.admin-privacy.device.add');
        Route::delete('settings/admin-privacy/device/{device}', [AdminSettingsController::class, 'removeAdminPrivacyDevice'])->name('settings.admin-privacy.device.remove');

        // Demo Activity
        Route::get('demo-activity',                             [AdminDemoActivityController::class, 'index'])->name('demo-activity.index');
        Route::post('demo-activity/settings',                   [AdminDemoActivityController::class, 'updateSettings'])->name('demo-activity.settings');
        Route::post('demo-activity/send-deposit',               [AdminDemoActivityController::class, 'manualDeposit'])->name('demo-activity.send-deposit');
        Route::post('demo-activity/send-withdrawal',            [AdminDemoActivityController::class, 'manualWithdrawal'])->name('demo-activity.send-withdrawal');
        Route::post('demo-activity/send-reinvest',              [AdminDemoActivityController::class, 'manualReinvest'])->name('demo-activity.send-reinvest');
        Route::post('demo-activity/fake-users',                      [AdminDemoActivityController::class, 'addFakeUser'])->name('demo-activity.fake-users.add');
        Route::post('demo-activity/fake-users/{fakeUser}/remove',    [AdminDemoActivityController::class, 'removeFakeUser'])->name('demo-activity.fake-users.remove');
        Route::post('demo-activity/fake-users/generate-bulk',        [AdminDemoActivityController::class, 'generateBulkFakeUsers'])->name('demo-activity.fake-users.generate-bulk');
        Route::post('demo-activity/fake-users/clear-all',            [AdminDemoActivityController::class, 'clearAllFakeUsers'])->name('demo-activity.fake-users.clear-all');
        Route::post('demo-activity/sync-rate',                       [AdminDemoActivityController::class, 'syncTrxRate'])->name('demo-activity.sync-rate');
        Route::post('demo-activity/reset-next-send/{type}',          [AdminDemoActivityController::class, 'resetNextSend'])->name('demo-activity.reset-next-send');

        // Platform Stats
        Route::get('settings/platform-stats',  [AdminSettingsController::class, 'platformStats'])->name('settings.platform-stats');
        Route::post('settings/platform-stats', [AdminSettingsController::class, 'updatePlatformStats'])->name('settings.platform-stats.update');

        // Affiliated Bots
        Route::get('settings/affiliated-bots',  [AdminSettingsController::class, 'affiliatedBots'])->name('settings.affiliated-bots');
        Route::post('settings/affiliated-bots', [AdminSettingsController::class, 'updateAffiliatedBots'])->name('settings.affiliated-bots.update');

        // Red Packets
        Route::get('red-packets',                                  [AdminRedPacketController::class, 'index'])->name('red-packets.index');
        Route::get('red-packets/create',                           [AdminRedPacketController::class, 'create'])->name('red-packets.create');

        // Admin Red Packet Tasks (modal-based, AJAX-friendly)
        Route::post('red-packets/admin-task',                      [AdminRedPacketController::class, 'storeAdminTask'])->name('red-packets.admin-task.store');
        Route::put('red-packets/admin-task/{task}',                [AdminRedPacketController::class, 'updateAdminTask'])->name('red-packets.admin-task.update');
        Route::post('red-packets/admin-task/{task}/toggle',        [AdminRedPacketController::class, 'toggleAdminTask'])->name('red-packets.admin-task.toggle');
        Route::delete('red-packets/admin-task/{task}',             [AdminRedPacketController::class, 'destroyAdminTask'])->name('red-packets.admin-task.destroy');

        // Legacy user red packet routes (kept for backward compatibility)
        Route::post('red-packets',                                  [AdminRedPacketController::class, 'store'])->name('red-packets.store');
        Route::post('red-packets/{packet}/toggle',                  [AdminRedPacketController::class, 'toggleStatus'])->name('red-packets.toggle');
        Route::delete('red-packets/{packet}',                       [AdminRedPacketController::class, 'destroy'])->name('red-packets.destroy');

        // Daily Bonus
        Route::get('daily-bonus',  [AdminDailyBonusController::class, 'index'])->name('daily-bonus.index');
        Route::post('daily-bonus', [AdminDailyBonusController::class, 'update'])->name('daily-bonus.update');

        // Support Chats
        Route::get('support',                        [AdminSupportController::class, 'index'])->name('support.index');
        Route::get('support/media/{message}',        [AdminSupportController::class, 'serveMedia'])->name('support.media');
        Route::get('support/{conversation}',         [AdminSupportController::class, 'show'])->name('support.show');
        Route::post('support/{conversation}/reply',  [AdminSupportController::class, 'reply'])->name('support.reply');
        Route::post('support/{conversation}/close',  [AdminSupportController::class, 'close'])->name('support.close');
        Route::post('support/{conversation}/ban',    [AdminSupportController::class, 'ban'])->name('support.ban');
        Route::post('support/{conversation}/unban',  [AdminSupportController::class, 'unban'])->name('support.unban');
    });
});

// Root redirect to admin
Route::get('/', fn() => redirect('/admin'));
