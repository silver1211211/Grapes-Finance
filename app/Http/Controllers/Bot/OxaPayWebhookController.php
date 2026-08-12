<?php

namespace App\Http\Controllers\Bot;

use App\Http\Controllers\Controller;
use App\Models\Deposit;
use App\Models\User;
use App\Models\PremiumPayment;
use App\Models\PiggyBankPayment;
use App\Services\PremiumService;
use App\Services\PiggyBankService;
use App\Services\ReferralService;
use App\Services\InvestmentService;
use App\Jobs\SendInvestmentChannelNotificationsJob;
use App\Services\OxaPayService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OxaPayWebhookController extends Controller
{
    public function __construct(
        private OxaPayService $oxaPay,
        private InvestmentService $investments,
        private TelegramService $telegram,
        private PremiumService $premiumService,
        private ReferralService $referrals,
        private PiggyBankService $piggyBankService,
    ) {}

    public function handle(Request $request)
    {
        // ── 1. Validate HMAC signature ────────────────────────────────────
        if (!$this->oxaPay->verifyWebhookSignature($request)) {
            Log::warning('OxaPay webhook: invalid HMAC signature', [
                'ip'   => $request->ip(),
                'hmac' => substr($request->header('HMAC', ''), 0, 16) . '...',
            ]);
            return response('OK', 200);
        }

        // ── 2. Log full callback payload ──────────────────────────────────
        $payload = $request->json()->all() ?: $request->all();

        Log::info('OxaPay webhook received', $this->oxaPay->safeResponseForLog($payload));

        // ── 3. Find deposit ───────────────────────────────────────────────
        $orderId = $payload['order_id'] ?? $payload['orderId'] ?? null;
        $trackId = $payload['track_id'] ?? $payload['trackId'] ?? null;

        $premiumPayment = $orderId ? PremiumPayment::where('reference', $orderId)->first() : null;
        if (!$premiumPayment && $trackId) $premiumPayment = PremiumPayment::where('oxapay_track_id', $trackId)->first();
        if ($premiumPayment) return $this->handlePremiumPayment($premiumPayment, $payload, $trackId);

        $piggyPayment = $orderId ? PiggyBankPayment::where('reference', $orderId)->first() : null;
        if (!$piggyPayment && $trackId) $piggyPayment = PiggyBankPayment::where('oxapay_track_id', $trackId)->first();
        if ($piggyPayment) return $this->handlePiggyBankPayment($piggyPayment, $payload, $trackId);

        $deposit = null;

        if ($orderId) {
            $deposit = Deposit::where('reference', $orderId)->first();
        }

        if (!$deposit && $trackId) {
            $deposit = Deposit::where('oxapay_track_id', $trackId)->first();
        }

        if (!$deposit) {
            Log::warning('OxaPay webhook: deposit not found', [
                'order_id' => $orderId,
                'track_id' => $trackId,
            ]);
            return response('OK', 200);
        }

        // ── 4. Normalize status ───────────────────────────────────────────
        $rawStatus = $payload['status'] ?? 'pending';
        $appStatus = $this->oxaPay->normalizePaymentStatus($rawStatus);

        $updateData = ['oxapay_track_id' => $trackId ?? $deposit->oxapay_track_id];

        // Extract blockchain txid — check root fields and txs array
        $txId = $payload['tx_id']   ?? $payload['txId']   ?? $payload['tx_hash']
              ?? ($payload['txs'][0]['tx_hash'] ?? null)
              ?? ($payload['txs'][0]['txHash']  ?? null)
              ?? null;

        if (!empty($txId)) {
            $updateData['blockchain_txid'] = $txId;
        }

        // ── 5. Non-success: update status and return ──────────────────────
        if ($appStatus !== 'success') {
            if ($deposit->status !== 'success') {
                $updateData['status'] = $appStatus;
            }

            // Send "awaiting confirmation" message once on first pending callback
            if ($appStatus === 'pending' && empty($deposit->metadata['pending_msg_id'])) {
                $pendingUser = User::find($deposit->user_id);
                if ($pendingUser) {
                    $pendingText = "⏳ <b>Deposit Received — Awaiting Confirmation</b>\n\n" .
                        "Your deposit has been received and is being confirmed on the blockchain.\n\n" .
                        "This usually takes a few minutes. We'll notify you once it's confirmed! 🔔";

                    $sentMsg = $this->telegram->sendMessage((int) $pendingUser->telegram_id, $pendingText);
                    $msgId   = $sentMsg['result']['message_id'] ?? null;

                    if ($msgId) {
                        $updateData['metadata'] = array_merge($deposit->metadata ?? [], [
                            'pending_msg_id' => $msgId,
                        ]);
                    }
                }
            }

            $deposit->update($updateData);
            return response('OK', 200);
        }

        // ── 6. Success: resolve real received amount then create investment ─
        try {
            $result = DB::transaction(function () use ($deposit, $updateData, $payload) {
                $deposit = Deposit::lockForUpdate()->find($deposit->id);

                if (!$deposit || $deposit->credited) {
                    Log::info('OxaPay webhook: deposit already processed, skipping', [
                        'deposit_id' => $deposit?->id,
                    ]);
                    return ['notify' => false, 'investment' => null, 'user' => null];
                }

                $user = User::lockForUpdate()->find($deposit->user_id);
                if (!$user) {
                    Log::error('OxaPay webhook: user not found', ['user_id' => $deposit->user_id]);
                    return ['notify' => false, 'investment' => null, 'user' => null];
                }

                // ── Resolve actual received TRX amount ────────────────────
                [$receivedCrypto, $webhookCurrency] = $this->extractReceivedCrypto($payload);
                $payCurrency = strtoupper((string) ($webhookCurrency ?: $deposit->pay_currency ?: 'TRX'));
                $realTrx     = $this->oxaPay->convertReceivedToTrx($receivedCrypto, $payCurrency);

                if ($realTrx <= 0) {
                    Log::error('OxaPay webhook: cannot resolve real TRX amount, skipping credit', [
                        'deposit_id'      => $deposit->id,
                        'received_crypto' => $receivedCrypto,
                        'pay_currency'    => $payCurrency,
                    ]);
                    $deposit->update(array_merge($updateData, ['status' => 'success']));
                    return ['notify' => false, 'investment' => null, 'user' => null];
                }

                // The one-time second-deposit promotion invests the real deposit plus 80%.
                // Only the real received amount remains on the deposit record, so the bonus never inflates withdrawal eligibility.
                $advertisedPromotion = $this->investments->advertisedDepositPromotion($realTrx);
                $promotion = $this->investments->secondDepositPromotion($user, $realTrx, $deposit->id);
                $depositPromotion = $advertisedPromotion['eligible'];
                $secondDepositPromotion = !$depositPromotion && $promotion['eligible'];
                $investmentAmount = $depositPromotion
                    ? $advertisedPromotion['investment_amount']
                    : ($secondDepositPromotion ? $promotion['investment_amount']
                    : ($user->isPremium() ? $realTrx * (1 + config('premium.deposit_bonus_percent') / 100) : $realTrx));
                $deposit->amount = $investmentAmount;

                $investment = $this->investments->createInvestmentFromDeposit($user, $deposit);
                app(\App\Services\VaultService::class)->accrueDeposit($user, $realTrx, $deposit->id);
                $investment->update(['metadata'=>array_merge($investment->metadata??[],['original_deposit_trx'=>$realTrx,'vault_locked_bonus_trx'=>round($realTrx*2,8)])]);
                if($depositPromotion){$investment->update(['metadata'=>array_merge($investment->metadata??[],['type'=>'deposit_promotion','bonus_percent'=>300,'bonus_trx'=>$advertisedPromotion['bonus_trx']])]);}
                if ($secondDepositPromotion) {
                    $investment->update(['metadata' => array_merge($investment->metadata ?? [], [
                        'type' => 'second_deposit_promotion',
                        'original_deposit_trx' => $realTrx,
                        'bonus_percent' => 80,
                        'bonus_trx' => $promotion['bonus_trx'],
                    ])]);
                }
                $this->piggyBankService->accrue($user, $realTrx);
                $user->increment('promotional_points', $realTrx);
                $this->referrals->creditDepositCommission($user, $realTrx, $deposit->id);

                $metaTxId = $payload['tx_id'] ?? $payload['txId'] ?? $payload['tx_hash']
                          ?? ($payload['txs'][0]['tx_hash'] ?? null)
                          ?? ($payload['txs'][0]['txHash']  ?? null)
                          ?? null;

                $deposit->update(array_merge($updateData, [
                    'amount'   => $realTrx,
                    'status'   => 'success',
                    'credited' => true,
                    'metadata' => array_merge($deposit->metadata ?? [], [
                        'callback_payload' => [
                            'track_id'        => $payload['track_id'] ?? $payload['trackId'] ?? null,
                            'status'          => $payload['status'] ?? null,
                            'tx_id'           => $metaTxId,
                            'received_crypto' => $receivedCrypto,
                            'pay_currency'    => $payCurrency,
                            'credited_trx'    => $realTrx,
                        ],
                        'auto_investment_id' => $investment->id,
                        'vault_bonus_trx'    => round($realTrx * 2, 8),
                        'premium_deposit_bonus_trx' => ($depositPromotion || $secondDepositPromotion) ? 0 : $investmentAmount - $realTrx,
                        'deposit_promotion' => $depositPromotion,
                        'deposit_promotion_bonus_percent' => $depositPromotion ? 300 : 0,
                        'deposit_promotion_bonus_trx' => $advertisedPromotion['bonus_trx'],
                        'second_deposit_promotion' => $secondDepositPromotion,
                        'second_deposit_bonus_percent' => $secondDepositPromotion ? 80 : 0,
                        'second_deposit_bonus_trx' => $promotion['bonus_trx'],
                    ]),
                ]));

                $restoredLegacyBalance = app(\App\Services\BotMigrationService::class)
                    ->restoreForQualifyingDeposit($user, $deposit, $realTrx);

                Log::info('OxaPay webhook: deposit credited', [
                    'deposit_id'      => $deposit->id,
                    'investment_id'   => $investment->id,
                    'user_id'         => $user->id,
                    'received_crypto' => $receivedCrypto,
                    'pay_currency'    => $payCurrency,
                    'credited_trx'    => $realTrx,
                ]);

                return ['notify' => true, 'investment' => $investment, 'user' => $user, 'restored_legacy_balance' => $restoredLegacyBalance];
            });

            if (($result['notify'] ?? false) && !empty($result['investment']) && !empty($result['user'])) {
                // Edit the pending "awaiting confirmation" message to "confirmed" if it was sent
                $pendingMsgId = $deposit->metadata['pending_msg_id'] ?? null;
                if ($pendingMsgId) {
                    $this->telegram->editMessageText(
                        (int) $result['user']->telegram_id,
                        (int) $pendingMsgId,
                        "✅ <b>Deposit Confirmed!</b>\n\nYour deposit has been confirmed on the blockchain. Your investment is now active! 🚀"
                    );
                }

                $this->telegram->sendMessage(
                    (int) $result['user']->telegram_id,
                    $this->investments->depositInvestmentMessage($result['investment'])
                );

                SendInvestmentChannelNotificationsJob::dispatch($result['investment']->id, 'deposit');

                // Idempotent: deposit ID guarantees this only counts once even on webhook retries
                app(\App\Services\DailyQuestService::class)->track(
                    $result['user'],
                    'make_1_new_deposit',
                    1,
                    'deposit_' . $deposit->id
                );
            }
        } catch (\Throwable $e) {
            Log::error('OxaPay webhook: auto-investment failed', [
                'deposit_id' => $deposit->id,
                'error'      => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
            ]);
            return response('OK', 200);
        }

        return response('OK', 200);
    }

    private function handlePremiumPayment(PremiumPayment $payment, array $payload, ?string $trackId)
    {
        $status=$this->oxaPay->normalizePaymentStatus($payload['status']??'pending');
        $txid=$payload['tx_id']??$payload['txId']??$payload['tx_hash']??($payload['txs'][0]['tx_hash']??null);
        if($status!=='success'){$payment->update(['status'=>$status,'oxapay_track_id'=>$trackId??$payment->oxapay_track_id,'blockchain_txid'=>$txid??$payment->blockchain_txid,'metadata'=>array_merge($payment->metadata??[],['last_callback_status'=>$payload['status']??null])]);return response('OK',200);}
        $activated=false;$user=null;
        DB::transaction(function()use($payment,$payload,$trackId,$txid,&$activated,&$user){$locked=PremiumPayment::lockForUpdate()->find($payment->id);if(!$locked||$locked->status==='paid')return;$user=User::lockForUpdate()->find($locked->user_id);if(!$user)return;$locked->update(['oxapay_track_id'=>$trackId??$locked->oxapay_track_id,'blockchain_txid'=>$txid,'metadata'=>array_merge($locked->metadata??[],['paid_callback'=>['status'=>$payload['status']??null,'track_id'=>$trackId,'txid'=>$txid]])]);$activated=$this->premiumService->activate($user,'oxapay',$locked);});
        if($activated&&$user)$this->telegram->sendMessage((int)$user->telegram_id,"⭐ <b>Premium Membership Activated!</b> 🎖\n\nYour <b>lifetime Premium Membership</b> is now active. All premium benefits have been applied to your account.\n\nUse <b>/premium</b> to view your membership status.");
        return response('OK',200);
    }

    private function handlePiggyBankPayment(PiggyBankPayment $payment,array $payload,?string $trackId)
    {
        $status=$this->oxaPay->normalizePaymentStatus($payload['status']??'pending'); $txid=$payload['tx_id']??$payload['txId']??$payload['tx_hash']??($payload['txs'][0]['tx_hash']??null);
        if($status!=='success'){if($payment->status!=='paid')$payment->update(['status'=>$status,'oxapay_track_id'=>$trackId??$payment->oxapay_track_id,'blockchain_txid'=>$txid??$payment->blockchain_txid]);return response('OK',200);}
        [$receivedCrypto,$receivedCurrency]=$this->extractReceivedCrypto($payload); $payCurrency=strtoupper((string)($receivedCurrency?:$payment->pay_currency));
        $requiredCrypto=(float)$payment->pay_amount;
        if($receivedCrypto<=0||$requiredCrypto<=0||$payCurrency!==strtoupper($payment->pay_currency)||$receivedCrypto+0.00000001<$requiredCrypto){$payment->update(['status'=>'underpaid','oxapay_track_id'=>$trackId??$payment->oxapay_track_id,'blockchain_txid'=>$txid??$payment->blockchain_txid,'metadata'=>array_merge($payment->metadata??[],['received_crypto'=>$receivedCrypto,'received_currency'=>$payCurrency])]);Log::warning('Piggy Bank payment was below the required amount',['payment_id'=>$payment->id]);return response('OK',200);}
        $paidTrx=$this->oxaPay->convertReceivedToTrx($receivedCrypto,$payCurrency); if($paidTrx<=0){Log::error('Piggy Bank payment TRX conversion unavailable',['payment_id'=>$payment->id,'pay_currency'=>$payCurrency]);return response('OK',200);}
        $payment->update(['oxapay_track_id'=>$trackId??$payment->oxapay_track_id,'blockchain_txid'=>$txid??$payment->blockchain_txid]); $result=$this->piggyBankService->claim($payment,$paidTrx);
        if($result['credited']){$amount=rtrim(rtrim(number_format($result['amount'],8,'.',''),'0'),'.');$this->telegram->sendMessage((int)$result['user']->telegram_id,"🐖 <b>Piggy Bank Claimed!</b>\n\n<b>{$amount} TRX</b> has been added to your balance.");}
        return response('OK',200);
    }

    /**
     * Extract the actual received crypto amount and its currency from the webhook payload.
     * Returns [float $amount, ?string $currency].
     */
    private function extractReceivedCrypto(array $payload): array
    {
        // 1. txs array — most reliable, contains actual on-chain transaction data
        $txs = $payload['txs'] ?? [];
        if (!empty($txs) && is_array($txs)) {
            $firstTx = is_array(reset($txs)) ? reset($txs) : [];
            $amount  = $firstTx['received_amount'] ?? $firstTx['receivedAmount'] ?? null;
            if ($amount !== null && (float) $amount > 0) {
                $currency = $firstTx['currency'] ?? $firstTx['coin'] ?? null;
                return [(float) $amount, $currency];
            }
        }

        // 2. pay_amount with pay_currency
        $payAmount = $payload['pay_amount'] ?? $payload['payAmount'] ?? null;
        if ($payAmount !== null && (float) $payAmount > 0) {
            $currency = $payload['pay_currency'] ?? $payload['payCurrency'] ?? null;
            return [(float) $payAmount, $currency];
        }

        // 3. root amount field with root currency
        return [(float) ($payload['amount'] ?? 0), $payload['currency'] ?? null];
    }
}
