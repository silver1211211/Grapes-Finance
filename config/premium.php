<?php
return [
    'price_usd' => (string) env('PREMIUM_LIFETIME_PRICE_USD', '88.98'),
    'payment_lifetime_minutes' => 30,
    'image_path' => env('PREMIUM_IMAGE_PATH', 'C:/Users/user/AppData/Local/Temp/codex-clipboard-58bfba7c-0dce-46dd-bcfa-91469fcc971c.png'),
    'deposit_bonus_percent' => (int) env('PREMIUM_DEPOSIT_BONUS_PERCENT', 10),
    'referral_bonus_multiplier' => (string) env('PREMIUM_REFERRAL_BONUS_MULTIPLIER', '1.5'),
];
