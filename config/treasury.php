<?php

return [
    'network' => env('TRON_NETWORK', 'mainnet'),
    'address' => env('TREASURY_TRON_ADDRESS'),
    'provider_url' => rtrim((string) env('TRON_FULL_HOST', 'https://api.trongrid.io'), '/'),
    'signer_url' => rtrim((string) env('TREASURY_SIGNER_URL', 'http://127.0.0.1:8787'), '/'),
    'signer_key_id' => env('TREASURY_SIGNER_KEY_ID', 'laravel'),
    'signer_secret' => env('TREASURY_SIGNER_HMAC_SECRET'),
    'timeout' => (int) env('TREASURY_SIGNER_TIMEOUT', 15),
    'required_confirmations' => (int) env('TRON_REQUIRED_CONFIRMATIONS', 1),
    'safety_reserve_sun' => (string) env('TREASURY_SAFETY_RESERVE_SUN', '1000000'),
    'low_balance_sun' => (string) env('TREASURY_LOW_BALANCE_SUN', '50000000'),
    'telegram_admin_id' => (string) env('WITHDRAWAL_TELEGRAM_ADMIN_ID', '5951238801'),
    'admin_password_hash' => env('WITHDRAWAL_ADMIN_PASSWORD_HASH'),
    'challenge_ttl' => (int) env('WITHDRAWAL_ADMIN_CHALLENGE_TTL', 300),
    'challenge_attempts' => (int) env('WITHDRAWAL_ADMIN_CHALLENGE_ATTEMPTS', 5),
];
