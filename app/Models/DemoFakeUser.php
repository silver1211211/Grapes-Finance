<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoFakeUser extends Model
{
    protected $fillable = ['grapes_id', 'referral_code', 'referral_link'];

    public static function generateReferralCode(string $grapesId): string
    {
        $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $grapesId = trim($grapesId);
        if ($grapesId === '' || !ctype_digit($grapesId)) {
            throw new \InvalidArgumentException('A numeric Grapes ID is required for a demo referral code.');
        }

        do {
            $code = $letters[random_int(0, 25)].$letters[random_int(0, 25)].$grapesId;
        } while (self::query()->where('referral_code', $code)->exists()
            || User::query()->where('referral_code', $code)->exists());

        return $code;
    }

    public function ensureReferralCode(): string
    {
        $code = strtoupper(trim((string) $this->referral_code));
        $expectedSuffix = preg_quote((string) $this->grapes_id, '/');
        if (preg_match('/^[A-Z]{2}'.$expectedSuffix.'$/', $code)) return $code;

        $query = parse_url((string) $this->referral_link, PHP_URL_QUERY) ?: '';
        parse_str($query, $params);
        $existing = strtoupper(trim((string) ($params['start'] ?? '')));
        $code = preg_match('/^[A-Z]{2}'.$expectedSuffix.'$/', $existing)
            ? $existing
            : self::generateReferralCode((string) $this->grapes_id);

        $this->forceFill([
            'referral_code' => $code,
            'referral_link' => self::buildReferralLink($code),
        ])->save();

        return $code;
    }

    public static function buildReferralLink(string $code): string
    {
        return 'https://t.me/'.config('telegram.bot_username').'?start='.rawurlencode($code);
    }
}
