<?php

namespace App\Services;

use App\Models\BotSetting;
use Illuminate\Support\Facades\Cache;

class SettingsService
{
    private const CACHE_TTL = 300; // 5 minutes
    private const CACHE_PREFIX = 'bot_setting_';

    public function get(string $key, mixed $default = null): mixed
    {
        return Cache::remember(self::CACHE_PREFIX . $key, self::CACHE_TTL, function () use ($key, $default) {
            return BotSetting::getValue($key, $default);
        });
    }

    public function set(string $key, mixed $value): void
    {
        BotSetting::setValue($key, $value);
        Cache::forget(self::CACHE_PREFIX . $key);
    }

    public function forget(string $key): void
    {
        Cache::forget(self::CACHE_PREFIX . $key);
    }

    public function all(string $group = null): array
    {
        $query = BotSetting::query();
        if ($group) {
            $query->where('group', $group);
        }
        return $query->pluck('value', 'key')->toArray();
    }
}
