<?php

namespace App\Services;

use App\Models\Deposit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\PremiumPayment;
use App\Models\PiggyBankPayment;

class OxaPayService
{
    // ── Currency sync constants ───────────────────────────────────────────
    private const CACHE_KEY   = 'oxapay_active_currency_symbols';
    private const CACHE_HOURS = 6;
    private const CURRENCIES_URL = 'https://api.oxapay.com/v1/common/currencies';

    // ── White Label payment endpoint ─────────────────────────────────────
    private const WHITE_LABEL_URL = 'https://api.oxapay.com/v1/payment/white-label';

    // ── Deposit lifetime in minutes (24 hours) ───────────────────────────
    private const PAYMENT_LIFETIME = 1440;

    /** Preferred coins in display order for the deposit menu. */
    private const PREFERRED = [
        'TRX', 'BTC', 'DOGE', 'LTC', 'BCH', 'XRP',
        'BNB', 'TON', 'USDT', 'USDC', 'ETH', 'POL',
        'SHIB', 'SOL', 'XMR', 'DAI', 'NOT', 'DOGS',
    ];

    /** Coins shown in the bot deposit keyboard. Must match OxaPay active currencies. */
    public const DEPOSIT_COINS = [
        'TRX',
        'BTC', 'DOGE', 'LTC', 'BCH',
        'XRP', 'BNB', 'TON', 'USDT',
        'USDC', 'ETH', 'POL', 'SHIB',
        'SOL', 'XMR', 'DAI', 'NOT',
        'DOGS',
    ];

    /** CoinGecko coin IDs for rate lookups. */
    private const COINGECKO_IDS = [
        'TRX'  => 'tron',
        'BTC'  => 'bitcoin',
        'DOGE' => 'dogecoin',
        'LTC'  => 'litecoin',
        'BCH'  => 'bitcoin-cash',
        'XRP'  => 'ripple',
        'BNB'  => 'binancecoin',
        'TON'  => 'the-open-network',
        'USDT' => 'tether',
        'USDC' => 'usd-coin',
        'ETH'  => 'ethereum',
        'POL'  => 'polygon-ecosystem-token',
        'SHIB' => 'shiba-inu',
        'SOL'  => 'solana',
        'XMR'  => 'monero',
        'DAI'  => 'dai',
        'NOT'  => 'notcoin',
        'DOGS' => 'dogs-2',
    ];

    /** Binance USDT pairs used for one-minute quote-price lookups. */
    private const BINANCE_USDT_SYMBOLS = [
        'BTC' => 'BTCUSDT', 'DOGE' => 'DOGEUSDT', 'LTC' => 'LTCUSDT',
        'BCH' => 'BCHUSDT', 'XRP' => 'XRPUSDT', 'BNB' => 'BNBUSDT',
        'TON' => 'TONUSDT', 'USDC' => 'USDCUSDT', 'ETH' => 'ETHUSDT',
        'POL' => 'POLUSDT', 'SHIB' => 'SHIBUSDT', 'SOL' => 'SOLUSDT',
        'XMR' => 'XMRUSDT', 'DAI' => 'DAIUSDT', 'NOT' => 'NOTUSDT',
        'DOGS' => 'DOGSUSDT',
    ];

    /** Default OxaPay network for each currency. */
    private const NETWORKS = [
        'BTC'  => 'Bitcoin',
        'ETH'  => 'Ethereum',
        'USDT' => 'Tron',
        'USDC' => 'BSC',
        'BNB'  => 'BSC',
        'DOGE' => 'Dogecoin',
        'POL'  => 'Polygon',
        'LTC'  => 'Litecoin',
        'SOL'  => 'Solana',
        'TRX'  => 'Tron',
        'SHIB' => 'BSC',
        'TON'  => 'The Open Network',
        'XMR'  => 'Monero',
        'DAI'  => 'Polygon',
        'BCH'  => 'BitcoinCash',
        'NOT'  => 'The Open Network',
        'DOGS' => 'The Open Network',
        'XRP'  => 'xrpl',
    ];

    private const USDT_NETWORKS = [
        'BEP20' => 'BSC',
        'ERC20' => 'Ethereum',
        'TRC20' => 'Tron',
        'Polygon' => 'Polygon',
    ];

    /** OxaPay-side minimums that are higher than the app-wide 1.2 TRX floor. */
    private const MIN_BASE_TRX = [
        'BTC' => 40.0,
    ];

    public function __construct(
        private SettingsService $settings,
    ) {}

    // ── Static Address payment ────────────────────────────────────────────

    private const STATIC_ADDRESS_URL = 'https://api.oxapay.com/v1/payment/static-address';

    /**
     * Create a Static Address via OxaPay.
     * No fixed amount — user sends any amount; webhook reports what actually arrived.
     */
    public function createStaticAddress(Deposit $deposit, ?string $networkOverride = null): array
    {
        $apiKey = $this->getMerchantApiKey();
        if (!$apiKey) {
            throw new \RuntimeException('OxaPay API key missing or not loaded.');
        }

        $callbackUrl = $this->getCallbackUrl();
        if (!$callbackUrl) {
            Log::error('Public URL is missing. Cannot create OxaPay callback URL.', [
                'deposit_id' => $deposit->id,
                'reference'  => $deposit->reference,
            ]);
            throw new \RuntimeException('Public URL is missing. Cannot create OxaPay callback URL.');
        }

        $payCurrency = strtoupper((string) ($deposit->pay_currency ?? $deposit->currency ?? 'TRX'));
        $network     = $networkOverride ?: $this->getNetworkForCurrency($payCurrency);

        if (!$network) {
            Log::error('OxaPay network mapping missing for static address.', [
                'deposit_id'  => $deposit->id,
                'reference'   => $deposit->reference,
                'pay_currency' => $payCurrency,
            ]);
            throw new \RuntimeException("OxaPay network mapping missing for {$payCurrency}.");
        }

        $payload = [
            'network'      => $network,
            'callback_url' => $callbackUrl,
            'order_id'     => $deposit->reference,
            'description'  => 'Grapes Finance Deposit',
        ];

        Log::info('OxaPay static-address request', [
            'order_id'     => $deposit->reference,
            'network'      => $network,
            'pay_currency' => $payCurrency,
            'callback_url' => $callbackUrl,
        ]);

        $response     = null;
        $maxAttempts  = 3;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = Http::timeout(30)
                    ->withHeaders([
                        'merchant_api_key' => $apiKey,
                        'Content-Type'     => 'application/json',
                        'Accept'           => 'application/json',
                    ])
                    ->post(self::STATIC_ADDRESS_URL, $payload);

                // 4xx = client error, no point retrying
                if ($response->successful() || $response->status() < 500) {
                    break;
                }

                Log::warning("OxaPay static-address attempt {$attempt}/{$maxAttempts} failed with HTTP {$response->status()}", [
                    'order_id' => $deposit->reference,
                ]);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                Log::warning("OxaPay static-address attempt {$attempt}/{$maxAttempts} connection error: {$e->getMessage()}", [
                    'order_id' => $deposit->reference,
                ]);
                if ($attempt === $maxAttempts) {
                    throw new \RuntimeException('OxaPay is temporarily unreachable. Please try again in a moment.');
                }
            }

            if ($attempt < $maxAttempts) {
                sleep(2);
            }
        }

        $json = $response->json();

        Log::info('OxaPay static-address response', [
            'status'   => $response->status(),
            'order_id' => $deposit->reference,
            'body'     => $this->safeResponseForLog(is_array($json) ? $json : $response->body()),
        ]);

        if (!$response->successful()) {
            $message = is_array($json)
                ? $this->extractOxaPayErrorMessage($json)
                : 'HTTP ' . $response->status();

            Log::error('OxaPay static-address HTTP error', [
                'status'   => $response->status(),
                'body'     => $this->safeResponseForLog(is_array($json) ? $json : $response->body()),
                'order_id' => $deposit->reference,
            ]);
            throw new \RuntimeException('OxaPay error: ' . $message);
        }

        if (!is_array($json)) {
            throw new \RuntimeException('OxaPay returned a non-JSON response.');
        }

        $status = (int) ($json['status'] ?? $json['result'] ?? 0);
        if (!in_array($status, [100, 200], true)) {
            Log::error('OxaPay static-address non-100 result', [
                'status'   => $status,
                'message'  => $this->extractOxaPayErrorMessage($json),
                'order_id' => $deposit->reference,
                'body'     => $this->safeResponseForLog($json),
            ]);
            throw new \RuntimeException('OxaPay error: ' . $this->extractOxaPayErrorMessage($json));
        }

        $data    = $json['data'] ?? $json;
        $address = $this->firstPresent($data, ['address', 'payAddress', 'paymentAddress', 'wallet']);

        if (!$address) {
            Log::error('OxaPay static-address response missing address', [
                'order_id' => $deposit->reference,
                'body'     => $this->safeResponseForLog($json),
            ]);
            throw new \RuntimeException('OxaPay did not return a payment address.');
        }

        $trackId = $this->firstPresent($data, ['track_id', 'trackId']);
        $qrCode  = $this->firstPresent($data, ['qr_code', 'qrCode', 'qrImage']);
        $memo    = (string) ($this->firstPresent($data, ['memo', 'tag', 'destination_tag']) ?? '');

        Log::info('OxaPay static-address parsed', [
            'order_id'        => $deposit->reference,
            'track_id'        => $trackId,
            'address_present' => true,
            'qr_code_present' => !empty($qrCode),
        ]);

        return [
            'track_id' => $trackId,
            'address'  => $address,
            'memo'     => $memo,
            'network'  => $this->firstPresent($data, ['network']) ?? $network,
            'qr_code'  => $qrCode,
            'raw'      => $json,
        ];
    }

    // ── White Label payment ───────────────────────────────────────────────

    /**
     * Create a White Label payment via OxaPay.
     * Returns normalized response array on success, throws on failure.
     */
    public function createWhiteLabelPayment(Deposit $deposit, ?string $networkOverride = null): array
    {
        $apiKey = $this->getMerchantApiKey();
        if (!$apiKey) {
            Log::error('OxaPay API key missing or not loaded.');
            throw new \RuntimeException('OxaPay API key missing or not loaded.');
        }

        $publicUrl = $this->getPublicUrl();
        if (!$publicUrl) {
            Log::error('Public URL is missing. Cannot create OxaPay callback URL.', [
                'deposit_id' => $deposit->id,
                'reference' => $deposit->reference,
            ]);
            throw new \RuntimeException('Public URL is missing. Cannot create OxaPay callback URL.');
        }

        $callbackUrl = $this->getCallbackUrl();
        $baseCurrency = strtoupper((string) ($deposit->currency ?: 'TRX'));
        $payCurrency = strtoupper((string) ($deposit->pay_currency ?? $baseCurrency));
        $network = $networkOverride ?: $this->getNetworkForCurrency($payCurrency);

        if (!$network) {
            Log::error('OxaPay network mapping missing.', [
                'deposit_id' => $deposit->id,
                'reference' => $deposit->reference,
                'pay_currency' => $payCurrency,
            ]);
            throw new \RuntimeException("OxaPay network mapping missing for {$payCurrency}.");
        }

        $payload = [
            'amount'      => (float) $deposit->amount,
            'currency'    => $baseCurrency,
            'pay_currency'=> $payCurrency,
            'network'     => $network,
            'lifetime'    => self::PAYMENT_LIFETIME,
            'callback_url'=> $callbackUrl,
            'order_id'    => $deposit->reference,
            'description' => 'Grapes Finance Deposit',
        ];

        Log::info('OxaPay white-label request', [
            'endpoint'     => self::WHITE_LABEL_URL,
            'order_id'     => $deposit->reference,
            'currency'     => $baseCurrency,
            'pay_currency' => $payCurrency,
            'network'      => $network,
            'amount'       => $payload['amount'],
            'callback_url' => $callbackUrl,
            'api_key_loaded' => true,
        ]);

        $response = Http::timeout(30)
            ->withHeaders([
                'merchant_api_key' => $apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->post(self::WHITE_LABEL_URL, $payload);

        $json = $response->json();

        Log::info('OxaPay white-label response', [
            'status' => $response->status(),
            'order_id' => $deposit->reference,
            'body' => $this->safeResponseForLog(is_array($json) ? $json : $response->body()),
        ]);

        if (!$response->successful()) {
            $message = is_array($json)
                ? $this->extractOxaPayErrorMessage($json)
                : 'HTTP ' . $response->status();

            Log::error('OxaPay white-label HTTP error', [
                'status'   => $response->status(),
                'body'     => $this->safeResponseForLog(is_array($json) ? $json : $response->body()),
                'order_id' => $deposit->reference,
                'message'  => $message,
            ]);
            throw new \RuntimeException('OxaPay error: ' . $message);
        }

        if (!is_array($json)) {
            throw new \RuntimeException('OxaPay returned a non-JSON response.');
        }

        $status = (int) ($json['status'] ?? $json['result'] ?? 0);
        if (!in_array($status, [100, 200], true)) {
            Log::error('OxaPay white-label non-100 result', [
                'status'   => $status,
                'message'  => $this->extractOxaPayErrorMessage($json),
                'order_id' => $deposit->reference,
                'body'     => $this->safeResponseForLog($json),
            ]);
            throw new \RuntimeException('OxaPay error: ' . $this->extractOxaPayErrorMessage($json));
        }

        $data = $json['data'] ?? $json;
        $address = $this->firstPresent($data, ['address', 'payAddress', 'paymentAddress', 'wallet']);

        if (!$address) {
            Log::error('OxaPay white-label response missing payment address', [
                'order_id' => $deposit->reference,
                'body' => $this->safeResponseForLog($json),
            ]);
            throw new \RuntimeException('OxaPay did not return a payment address.');
        }

        $trackId = $this->firstPresent($data, ['track_id', 'trackId', 'order_id', 'orderId']);
        $qrCode = $this->firstPresent($data, ['qr_code', 'qrCode', 'qrImage']);

        Log::info('OxaPay white-label parsed payment', [
            'order_id' => $deposit->reference,
            'track_id' => $trackId,
            'address_present' => true,
            'qr_code_present' => !empty($qrCode),
        ]);

        return [
            'track_id'    => $trackId,
            'address'     => $address,
            'amount'      => $this->firstPresent($data, ['amount']) ?? (float) $deposit->amount,
            'currency'    => strtoupper((string) ($this->firstPresent($data, ['currency']) ?? $baseCurrency)),
            'pay_amount'  => $this->firstPresent($data, ['pay_amount']) ?? (float) $deposit->amount,
            'pay_currency'=> strtoupper((string) ($this->firstPresent($data, ['pay_currency']) ?? $payCurrency)),
            'rate'        => $this->firstPresent($data, ['rate']),
            'network'     => $this->firstPresent($data, ['network']) ?? $network,
            'expired_date' => $this->firstPresent($data, ['expired_at', 'expiredDate', 'expiration']),
            'qr_code'     => $qrCode,
            'raw'         => $json,
        ];
    }

    public function createPremiumWhiteLabelPayment(PremiumPayment $payment, ?string $networkOverride = null): array
    {
        $apiKey = $this->getMerchantApiKey();
        if (!$apiKey || !$this->getCallbackUrl()) throw new \RuntimeException('OxaPay or the public callback URL is not configured.');
        $network = $networkOverride ?: $this->getNetworkForCurrency($payment->pay_currency);
        if (!$network) throw new \RuntimeException('The selected payment network is unavailable.');
        $response = Http::timeout(30)->withHeaders(['merchant_api_key'=>$apiKey,'Accept'=>'application/json'])->post(self::WHITE_LABEL_URL,[
            'amount'=>(float)$payment->price_usd,'currency'=>'USD','pay_currency'=>$payment->pay_currency,
            'network'=>$network,'lifetime'=>config('premium.payment_lifetime_minutes'),'callback_url'=>$this->getCallbackUrl(),
            'order_id'=>$payment->reference,'description'=>'Grapes Finance Lifetime Premium Membership',
        ]);
        $json=$response->json();
        if(!$response->successful()||!is_array($json)||!in_array((int)($json['status']??$json['result']??0),[100,200],true))throw new \RuntimeException('OxaPay could not create the premium payment.');
        $data=$json['data']??$json;$address=$this->firstPresent($data,['address','payAddress','paymentAddress','wallet']);
        if(!$address)throw new \RuntimeException('OxaPay did not return a payment address.');
        return ['track_id'=>$this->firstPresent($data,['track_id','trackId']),'address'=>$address,'memo'=>$this->firstPresent($data,['memo','tag','destination_tag']),'pay_amount'=>$this->firstPresent($data,['pay_amount','payAmount','amount']),'network'=>$this->firstPresent($data,['network'])??$network,'qr_code'=>$this->firstPresent($data,['qr_code','qrCode','qrImage']),'raw'=>$json];
    }

    public function createPiggyBankWhiteLabelPayment(PiggyBankPayment $payment, ?string $networkOverride = null): array
    {
        $apiKey=$this->getMerchantApiKey(); if(!$apiKey||!$this->getCallbackUrl()) throw new \RuntimeException('OxaPay or the public callback URL is not configured.');
        $network=$networkOverride?:$this->getNetworkForCurrency($payment->pay_currency); if(!$network) throw new \RuntimeException('The selected payment network is unavailable.');
        $response=Http::timeout(30)->withHeaders(['merchant_api_key'=>$apiKey,'Accept'=>'application/json'])->post(self::WHITE_LABEL_URL,['amount'=>(float)$payment->price_usd,'currency'=>'USD','pay_currency'=>$payment->pay_currency,'network'=>$network,'lifetime'=>config('piggy_bank.payment_lifetime_minutes'),'callback_url'=>$this->getCallbackUrl(),'order_id'=>$payment->reference,'description'=>'Grapes Finance Piggy Bank Claim']);
        $json=$response->json(); if(!$response->successful()||!is_array($json)||!in_array((int)($json['status']??$json['result']??0),[100,200],true)) throw new \RuntimeException('OxaPay could not create the Piggy Bank payment.');
        $data=$json['data']??$json; $address=$this->firstPresent($data,['address','payAddress','paymentAddress','wallet']); if(!$address) throw new \RuntimeException('OxaPay did not return a payment address.');
        return ['track_id'=>$this->firstPresent($data,['track_id','trackId']),'address'=>$address,'memo'=>$this->firstPresent($data,['memo','tag','destination_tag']),'pay_amount'=>$this->firstPresent($data,['pay_amount','payAmount','amount']),'network'=>$this->firstPresent($data,['network'])??$network,'qr_code'=>$this->firstPresent($data,['qr_code','qrCode','qrImage']),'raw'=>$json];
    }

    public function getNetworkForCurrency(string $currency): ?string
    {
        return self::NETWORKS[strtoupper($currency)] ?? null;
    }

    public function getUsdtDepositNetworks(): array
    {
        return self::USDT_NETWORKS;
    }

    public function minimumBaseTrxForCurrency(string $currency, float $default = 1.2): float
    {
        return max($default, self::MIN_BASE_TRX[strtoupper($currency)] ?? $default);
    }

    public function getMerchantApiKey(): ?string
    {
        $apiKey = trim((string) $this->settings->get('oxapay_merchant_api_key', ''));

        return $apiKey !== '' && !in_array(strtolower($apiKey), ['set', 'missing', 'configured'], true)
            ? $apiKey
            : null;
    }

    public function getPublicUrl(): ?string
    {
        $publicUrl = trim((string) config('app.url', ''));
        $publicUrl = rtrim($publicUrl, '/');

        return str_starts_with($publicUrl, 'https://') ? $publicUrl : null;
    }

    public function getCallbackUrl(): ?string
    {
        $publicUrl = $this->getPublicUrl();

        return $publicUrl ? $publicUrl . '/webhook/oxapay' : null;
    }

    // ── Live coin rate (CoinGecko) ────────────────────────────────────────

    /**
     * Returns how many units of $coin equal 1 TRX. The TRX side uses the
     * same one-minute TRX/USDT rate used by treasury and notifications.
     */
    public function getCoinRateVsTrx(string $coin): float
    {
        $coin = strtoupper($coin);
        if ($coin === 'TRX') return 1.0;

        $trxUsd = (float) $this->settings->get('trx_usd_rate', 0);
        if ($trxUsd <= 0) return 0.0;

        if ($coin === 'USDT') return $trxUsd;

        $coinId = self::COINGECKO_IDS[$coin] ?? null;

        if (!$coinId) return 0.0;

        $cacheKey = 'coin_rate_trx_' . strtolower($coin);
        $coinUsd = (float) cache()->get($cacheKey, 0);

        if ($coinUsd <= 0) {
            $coinUsd = $this->getBinanceCoinUsdPrice($coin);
        }

        if ($coinUsd <= 0) {
            try {
                $prices = cache()->remember('coingecko_supported_coin_usd_prices', 60, function (): array {
                    $response = Http::timeout(8)->get(
                        'https://api.coingecko.com/api/v3/simple/price',
                        ['ids' => implode(',', array_values(self::COINGECKO_IDS)), 'vs_currencies' => 'usd']
                    );

                    return $response->successful() ? $response->json() : [];
                });
                $coinUsd = (float) ($prices[$coinId]['usd'] ?? 0);
                if ($coinUsd > 0) cache()->put($cacheKey, $coinUsd, 60);
            } catch (\Throwable $e) {
                Log::warning('CoinGecko rate fetch failed: ' . $e->getMessage());
            }
        }

        return $coinUsd > 0 ? ($trxUsd / $coinUsd) : 0.0;
    }

    private function getBinanceCoinUsdPrice(string $coin): float
    {
        $symbol = self::BINANCE_USDT_SYMBOLS[$coin] ?? null;
        if (!$symbol) return 0.0;

        try {
            $prices = cache()->remember('binance_usdt_ticker_prices', 60, function (): array {
                $response = Http::timeout(10)
                    ->get('https://data-api.binance.vision/api/v3/ticker/price');

                if (!$response->successful()) return [];

                return collect($response->json())
                    ->filter(fn ($row) => isset($row['symbol'], $row['price']))
                    ->mapWithKeys(fn ($row) => [$row['symbol'] => (float) $row['price']])
                    ->all();
            });

            $price = (float) ($prices[$symbol] ?? 0);
            if ($price > 0) cache()->put('coin_rate_trx_' . strtolower($coin), $price, 60);

            return $price;
        } catch (\Throwable $e) {
            Log::warning('Binance coin rate fetch failed: ' . $e->getMessage());
            return 0.0;
        }
    }

    /**
     * Convert a received crypto amount to its TRX equivalent using live rates.
     * Returns 0.0 if the rate is unavailable.
     */
    public function convertReceivedToTrx(float $receivedAmount, string $payCurrency): float
    {
        if ($receivedAmount <= 0) return 0.0;

        $payCurrency = strtoupper(trim($payCurrency));

        if ($payCurrency === 'TRX') return round($receivedAmount, 8);

        $rate = $this->getCoinRateVsTrx($payCurrency);

        if ($rate <= 0) {
            Log::warning('OxaPay: convertReceivedToTrx rate unavailable', [
                'pay_currency'    => $payCurrency,
                'received_amount' => $receivedAmount,
            ]);
            return 0.0;
        }

        return round($receivedAmount / $rate, 8);
    }

    // ── Webhook signature verification ────────────────────────────────────

    /**
     * Verify OxaPay HMAC-SHA512 signature from webhook callback.
     * OxaPay signs the raw body with the merchant API key.
     */
    public function verifyWebhookSignature(Request $request): bool
    {
        $apiKey = $this->getMerchantApiKey();
        if (!$apiKey) {
            Log::warning('OxaPay webhook: API key missing, cannot verify signature.');
            return false;
        }

        $hmacHeader = $request->header('HMAC') ?? '';
        if (empty($hmacHeader)) {
            Log::warning('OxaPay webhook: HMAC header missing.');
            return false;
        }

        $body     = $request->getContent();
        $expected = hash_hmac('sha512', $body, $apiKey);

        return hash_equals($expected, $hmacHeader);
    }

    // ── Status normalization ──────────────────────────────────────────────

    public function normalizePaymentStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'paid', 'confirmed', 'complete', 'completed', 'success' => 'success',
            'waiting', 'pending', 'confirming', 'processing', 'paying' => 'pending',
            'expired'                                                => 'expired',
            'failed', 'cancelled', 'canceled', 'error'              => 'failed',
            default                                                  => 'pending',
        };
    }

    // ── Currency sync (existing) ──────────────────────────────────────────

    public function getActiveCurrencySymbols(bool $fresh = false): array
    {
        if (!$fresh && cache()->has(self::CACHE_KEY)) {
            return cache()->get(self::CACHE_KEY);
        }

        try {
            $response = Http::timeout(15)->get(self::CURRENCIES_URL);

            if (!$response->successful()) {
                Log::warning('OxaPay currencies API non-200', [
                    'status' => $response->status(),
                    'body'   => substr($response->body(), 0, 300),
                ]);
                return cache()->get(self::CACHE_KEY, []);
            }

            $json    = $response->json();
            $data    = $json['data'] ?? [];
            $symbols = [];

            foreach ($data as $currency) {
                $symbol = $currency['symbol'] ?? null;
                $active = $currency['status'] ?? false;
                if ($symbol && $active) {
                    $symbols[] = strtoupper(trim($symbol));
                }
            }

            $symbols = array_values(array_unique($symbols));
            cache()->put(self::CACHE_KEY, $symbols, now()->addHours(self::CACHE_HOURS));

            Log::info('OxaPay currencies synced', ['count' => count($symbols)]);

            return $symbols;

        } catch (\Throwable $e) {
            Log::error('OxaPay currencies sync exception', ['error' => $e->getMessage()]);
            return cache()->get(self::CACHE_KEY, []);
        }
    }

    public function getSupportedDepositCoins(bool $fresh = false): array
    {
        $supported = $this->getActiveCurrencySymbols($fresh);
        if (empty($supported)) {
            return self::PREFERRED;
        }
        return array_values(array_filter(self::PREFERRED, fn($c) => in_array($c, $supported)));
    }

    public function isCoinSupported(string $coin): bool
    {
        $supported = $this->getActiveCurrencySymbols();
        return empty($supported) || in_array(strtoupper($coin), $supported);
    }

    public function clearCache(): void
    {
        cache()->forget(self::CACHE_KEY);
    }

    public function getCacheInfo(): array
    {
        $symbols = cache()->get(self::CACHE_KEY);
        return [
            'cached'  => $symbols !== null,
            'count'   => $symbols !== null ? count($symbols) : 0,
            'symbols' => $symbols ?? [],
        ];
    }

    public function safeResponseForLog(mixed $response): mixed
    {
        if (is_string($response)) {
            return substr($response, 0, 2000);
        }

        if (!is_array($response)) {
            return $response;
        }

        $safe = $response;
        foreach (['merchant', 'merchant_api_key', 'api_key', 'key', 'secret'] as $secretKey) {
            if (array_key_exists($secretKey, $safe)) {
                $safe[$secretKey] = '[redacted]';
            }
        }

        return $safe;
    }

    private function firstPresent(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null && $data[$key] !== '') {
                return $data[$key];
            }
        }

        return null;
    }

    private function extractOxaPayErrorMessage(array $json): string
    {
        if (!empty($json['error']) && is_array($json['error']) && !empty($json['error']['message'])) {
            return (string) $json['error']['message'];
        }

        if (!empty($json['message']) && is_string($json['message'])) {
            return $json['message'];
        }

        if (!empty($json['error'])) {
            if (is_string($json['error'])) {
                return $json['error'];
            }

            if (is_array($json['error'])) {
                return json_encode($json['error']);
            }
        }

        return 'Unknown error';
    }
}
