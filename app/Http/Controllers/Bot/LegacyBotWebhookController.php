<?php

namespace App\Http\Controllers\Bot;

use App\Http\Controllers\Controller;
use App\Models\BotVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class LegacyBotWebhookController extends Controller
{
    public function handle(Request $request, string $key): JsonResponse
    {
        $secret = (string) config('telegram.webhook_secret');
        if ($secret !== '' && !hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            return response()->json(['ok' => false], 401);
        }
        $version = BotVersion::where('webhook_key', $key)->where('is_current', false)->firstOrFail();
        $message = $request->input('message');
        if (!is_array($message) || !str_starts_with(trim((string)($message['text'] ?? '')), '/start')) return response()->json(['ok' => true]);
        $chatId = $message['chat']['id'] ?? null;
        $current = BotVersion::current();
        if (!$chatId || !$current) return response()->json(['ok' => true]);

        $api = 'https://api.telegram.org/bot'.$version->bot_token.'/sendMessage';
        Http::asForm()->post($api, ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'text' =>
            "🚫🚫🚫🚫🚫🚫🚫🚫 <b>GRAPES VERSION ENDED</b>\n\nThis Grapes bot is no longer active.\n\nPlease continue with the new version below."]);
        $username = ltrim($current->bot_username, '@');
        Http::asForm()->post($api, ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'text' =>
            "🍇🍇🍇🍇🍇🍇🍇🍇 <b>NEW GRAPES VERSION</b>\n\n<b>New Bot:</b> <a href=\"https://t.me/{$username}\">@{$username}</a>\n\nTap the username above to continue."]);
        return response()->json(['ok' => true]);
    }
}
