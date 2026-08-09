<?php

namespace Tests\Unit;

use App\Services\TelegramService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramServicePhotoTest extends TestCase
{
    public function test_it_reuses_a_cached_telegram_file_id_for_configured_images(): void
    {
        $url = 'https://images.example.test/welcome.jpg';
        Cache::forever('telegram_photo_file_id:' . sha1($url), 'cached-photo-id');
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['photo' => []]])]);

        $response = app(TelegramService::class)->sendPhoto(123, $url, 'Welcome');

        $this->assertTrue($response['ok']);
        Http::assertSent(function (Request $request): bool {
            return $request['photo'] === 'cached-photo-id';
        });
    }

    public function test_it_retries_a_transient_photo_failure_and_caches_the_returned_file_id(): void
    {
        $url = 'https://images.example.test/new-welcome.jpg';
        Http::fakeSequence()
            ->push('temporary failure', 500)
            ->push([
                'ok' => true,
                'result' => ['photo' => [['file_id' => 'small-id'], ['file_id' => 'largest-id']]],
            ], 200);

        $response = app(TelegramService::class)->sendPhoto(123, $url, 'Welcome');

        $this->assertTrue($response['ok']);
        $this->assertSame('largest-id', Cache::get('telegram_photo_file_id:' . sha1($url)));
        Http::assertSentCount(2);
    }
}
