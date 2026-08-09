<?php

namespace App\Support;

final class TronAddress
{
    private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function isValid(?string $address): bool
    {
        if (!$address || strlen($address) !== 34 || $address[0] !== 'T') return false;
        $decoded = self::decodeBase58($address);
        if ($decoded === null || strlen($decoded) !== 25 || ord($decoded[0]) !== 0x41) return false;
        $payload = substr($decoded, 0, 21);
        return hash_equals(substr($decoded, 21, 4), substr(hash('sha256', hash('sha256', $payload, true), true), 0, 4));
    }

    public static function fromHex(?string $hex): ?string
    {
        $hex = strtolower(trim((string) $hex));
        if (!preg_match('/^41[0-9a-f]{40}$/', $hex)) return null;
        $payload = hex2bin($hex);
        if ($payload === false) return null;
        $checksum = substr(hash('sha256', hash('sha256', $payload, true), true), 0, 4);
        return self::encodeBase58($payload.$checksum);
    }

    private static function encodeBase58(string $input): string
    {
        $digits = [0];
        foreach (array_values(unpack('C*', $input)) as $byte) {
            $carry = $byte;
            for ($i = 0, $n = count($digits); $i < $n; $i++) {
                $carry += $digits[$i] << 8;
                $digits[$i] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
            while ($carry > 0) {
                $digits[] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
        }
        foreach (array_values(unpack('C*', $input)) as $byte) {
            if ($byte !== 0) break;
            $digits[] = 0;
        }
        return implode('', array_map(fn (int $digit) => self::ALPHABET[$digit], array_reverse($digits)));
    }

    private static function decodeBase58(string $input): ?string
    {
        $bytes = [0];
        foreach (str_split($input) as $char) {
            $value = strpos(self::ALPHABET, $char);
            if ($value === false) return null;
            $carry = $value;
            for ($i = 0, $n = count($bytes); $i < $n; $i++) {
                $carry += $bytes[$i] * 58;
                $bytes[$i] = $carry & 0xff;
                $carry >>= 8;
            }
            while ($carry > 0) { $bytes[] = $carry & 0xff; $carry >>= 8; }
        }
        foreach (str_split($input) as $char) { if ($char !== '1') break; $bytes[] = 0; }
        return implode('', array_map('chr', array_reverse($bytes)));
    }
}
