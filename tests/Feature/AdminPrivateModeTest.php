<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminPrivateMode;
use App\Models\Admin;
use App\Models\AdminTrustedDevice;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AdminPrivateModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_mode_redirects_and_logs_out_an_untrusted_device(): void
    {
        $request = $this->requestWithSession();
        $request->session()->put(['admin_logged_in' => true, 'admin_id' => 1]);

        $response = (new AdminPrivateMode($this->activeSettings()))->handle(
            $request,
            fn (): Response => new Response('admin')
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://adsgalaxy.online', $response->headers->get('Location'));
        $this->assertFalse($request->session()->has('admin_logged_in'));
    }

    public function test_private_mode_allows_only_the_browser_with_the_trusted_token(): void
    {
        $admin = Admin::create([
            'name' => 'Admin', 'username' => 'admin', 'password' => 'unused', 'role' => 'owner',
        ]);
        $token = str_repeat('a', 80);
        AdminTrustedDevice::create([
            'admin_id' => $admin->id,
            'token_hash' => hash('sha256', $token),
            'ip_address' => '203.0.113.10',
        ]);

        $request = $this->requestWithSession([AdminPrivateMode::DEVICE_COOKIE => $token]);
        $request->session()->put(['admin_logged_in' => true, 'admin_id' => $admin->id]);

        $response = (new AdminPrivateMode($this->activeSettings()))->handle(
            $request,
            fn (): Response => new Response('admin')
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    private function activeSettings(): SettingsService
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->method('get')->with('admin_private_mode', 'inactive')->willReturn('active');
        return $settings;
    }

    private function requestWithSession(array $cookies = []): Request
    {
        $request = Request::create('/admin/settings', 'GET', cookies: $cookies);
        $session = app('session')->driver();
        $session->start();
        $request->setLaravelSession($session);
        return $request;
    }
}
