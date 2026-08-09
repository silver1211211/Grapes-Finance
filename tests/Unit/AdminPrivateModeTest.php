<?php

namespace Tests\Unit;

use App\Http\Middleware\AdminPrivateMode;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class AdminPrivateModeTest extends TestCase
{
    public function test_private_mode_redirects_an_unapproved_admin_ip(): void
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->method('get')->willReturnMap([
            ['admin_private_mode', 'inactive', 'active'],
            ['admin_private_allowed_ips', '[]', '["203.0.113.10"]'],
        ]);
        $request = Request::create('/admin/login', 'GET', server: [
            'HTTP_CF_CONNECTING_IP' => '198.51.100.22',
        ]);

        $response = (new AdminPrivateMode($settings))->handle(
            $request,
            fn (): Response => new Response('admin')
        );

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://adsgalaxy.online', $response->headers->get('Location'));
    }

    public function test_private_mode_allows_an_approved_admin_ip(): void
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->method('get')->willReturnMap([
            ['admin_private_mode', 'inactive', 'active'],
            ['admin_private_allowed_ips', '[]', '["203.0.113.10"]'],
        ]);
        $request = Request::create('/admin/login', 'GET', server: [
            'HTTP_CF_CONNECTING_IP' => '203.0.113.10',
        ]);

        $response = (new AdminPrivateMode($settings))->handle(
            $request,
            fn (): Response => new Response('admin')
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('admin', $response->getContent());
    }

    public function test_disabled_private_mode_does_not_restrict_admin_routes(): void
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->method('get')->with('admin_private_mode', 'inactive')->willReturn('inactive');

        $response = (new AdminPrivateMode($settings))->handle(
            Request::create('/admin/login'),
            fn (): Response => new Response('admin')
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
