<?php

namespace App\Http\Controllers\Bot;

use App\Http\Controllers\Controller;
use App\Services\BotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(
        private BotService $botService,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $update = $request->all();

        Log::info('Webhook hit', [
            'ip' => $request->ip(),
            'update_id' => $update['update_id'] ?? null,
            'message_text' => $update['message']['text'] ?? null,
            'chat_id' => $update['message']['chat']['id'] ?? $update['callback_query']['message']['chat']['id'] ?? null,
            'callback' => $update['callback_query']['data'] ?? null,
            'from' => $update['message']['from']['id'] ?? $update['callback_query']['from']['id'] ?? null,
        ]);

        $secret = config('telegram.webhook_secret');
        if ($secret) {
            $headerSecret = $request->header('X-Telegram-Bot-Api-Secret-Token');
            if ($headerSecret !== $secret) {
                Log::warning('Webhook: invalid secret token.', ['received' => substr((string) $headerSecret, 0, 10)]);
                return response()->json(['ok' => false], 401);
            }
        }

        if (!empty($update)) {
            app()->terminating(function () use ($update): void {
                try {
                    Log::info('Webhook: processing after response', [
                        'update_id' => $update['update_id'] ?? null,
                    ]);

                    $this->botService->handleUpdate($update);

                } catch (\Throwable $e) {
                    Log::error('Webhook: update processing failed after response', [
                        'update_id' => $update['update_id'] ?? null,
                        'message' => $e->getMessage(),
                        'class' => get_class($e),
                        'file' => $e->getFile() . ':' . $e->getLine(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            });
        }

        return response()->json(['ok' => true]);
    }
}
