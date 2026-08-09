<?php

namespace App\Support;

use InvalidArgumentException;

final class TrxAmount
{
    public const SUN_PER_TRX = 1_000_000;

    public static function toSun(string|int|float $trx): int
    {
        $value = trim((string) $trx);
        if (!preg_match('/^\d+(?:\.\d{1,6})?$/', $value)) {
            throw new InvalidArgumentException('TRX amount must have at most 6 decimal places.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $sun = ((int) $whole * self::SUN_PER_TRX) + (int) str_pad($fraction, 6, '0');
        if ($sun < 0) throw new InvalidArgumentException('TRX amount cannot be negative.');
        return $sun;
    }

    /**
     * Convert an internal decimal balance/limit to spendable SUN without
     * changing the stored value or rounding above the available amount.
     */
    public static function toSunFloor(string|int|float $trx): int
    {
        $value = trim((string) $trx);
        if (!preg_match('/^\d+(?:\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('Invalid TRX amount.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = substr(str_pad($fraction, 6, '0'), 0, 6);
        $sun = ((int) $whole * self::SUN_PER_TRX) + (int) $fraction;

        if ($sun < 0) throw new InvalidArgumentException('TRX amount cannot be negative.');

        return $sun;
    }

    public static function fromSun(int $sun): string
    {
        $whole = intdiv($sun, self::SUN_PER_TRX);
        $fraction = rtrim(str_pad((string) ($sun % self::SUN_PER_TRX), 6, '0', STR_PAD_LEFT), '0');
        return $fraction === '' ? (string) $whole : "$whole.$fraction";
    }
}
