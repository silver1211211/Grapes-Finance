<?php

namespace App\Http\Middleware;

use App\Models\AdminTrustedDevice;
use App\Services\SettingsService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminPrivateMode
{
    private const REDIRECT_URL = 'https://adsgalaxy.online';
    public const DEVICE_COOKIE = 'grapes_admin_device';

    public function __construct(private SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->settings->get('admin_private_mode', 'inactive') !== 'active') {
            return $next($request);
        }

        $token = trim((string) $request->cookie(self::DEVICE_COOKIE, ''));
        $device = $token === '' ? null : AdminTrustedDevice::where('token_hash', hash('sha256', $token))->first();
        $sessionAdminId = (int) $request->session()->get('admin_id', 0);

        if (!$device || ($sessionAdminId > 0 && $device->admin_id !== $sessionAdminId)) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return new RedirectResponse(self::REDIRECT_URL);
        }

        $device->forceFill([
            'ip_address' => self::clientIp($request),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'last_seen_at' => now(),
        ])->save();

        return $next($request);
    }

    public static function clientIp(Request $request): string
    {
        foreach (['CF-Connecting-IP', 'X-Real-IP'] as $header) {
            $candidate = trim((string) $request->header($header));

            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }

        return (string) $request->ip();
    }

}
