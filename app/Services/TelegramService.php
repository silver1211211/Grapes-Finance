<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    private string $token;
    private string $apiBase;

    public function __construct()
    {
        $this->token   = config('telegram.bot_token', '');
        $this->apiBase = "https://api.telegram.org/bot{$this->token}";
    }

    public function tokenIsSet(): bool
    {
        return !empty($this->token);
    }

    public function sendMessage(string|int $chatId, string $text, array $extra = []): ?array
    {
        return $this->call('sendMessage', array_merge([
            'chat_id'    => $this->normalizeChatId($chatId),
            'text'       => $text,
            'parse_mode' => 'HTML',
        ], $extra));
    }

    public function sendPhoto(string|int $chatId, string $photo, string $caption = '', array $extra = []): ?array
    {
        $cacheKey = 'telegram_photo_file_id:' . sha1($photo);
        $cachedFileId = Cache::get($cacheKey);

        if (is_string($cachedFileId) && $cachedFileId !== '') {
            $cachedResponse = $this->call('sendPhoto', array_merge([
                'chat_id'    => $this->normalizeChatId($chatId),
                'photo'      => $cachedFileId,
                'caption'    => $caption,
                'parse_mode' => 'HTML',
            ], $extra));

            if ($cachedResponse['ok'] ?? false) {
                return $cachedResponse;
            }

            Cache::forget($cacheKey);
        }

        // Telegram treats a Windows path such as C:/... as an HTTP URL. Upload
        // local images as multipart data instead of passing the path directly.
        if (is_file($photo)) {
            try {
                $fields = array_merge([
                    'chat_id' => (string) $this->normalizeChatId($chatId),
                    'caption' => $caption,
                    'parse_mode' => 'HTML',
                ], $extra);
                if (isset($fields['reply_markup']) && is_array($fields['reply_markup'])) {
                    $fields['reply_markup'] = json_encode($fields['reply_markup']);
                }
                $httpResponse = Http::connectTimeout(15)->timeout(60)->retry(2, 750)
                    ->attach('photo', file_get_contents($photo), basename($photo))
                    ->post("{$this->apiBase}/sendPhoto", $fields);
                $response = $httpResponse->json();
                Log::info('Telegram [sendPhotoLocal] response', [
                    'status' => $httpResponse->status(),
                    'file' => basename($photo),
                    'response' => is_array($response) ? $response : $httpResponse->body(),
                ]);
                if (is_array($response) && ($response['ok'] ?? false)) {
                    $sizes = $response['result']['photo'] ?? [];
                    $largest = is_array($sizes) && $sizes !== [] ? end($sizes) : null;
                    $fileId = is_array($largest) ? ($largest['file_id'] ?? null) : null;
                    if (is_string($fileId) && $fileId !== '') Cache::forever($cacheKey, $fileId);
                }
                return is_array($response) ? $response : null;
            } catch (\Throwable $e) {
                Log::error('Telegram local photo upload failed', ['file' => basename($photo), 'error_type' => get_class($e)]);
                return null;
            }
        }

        $params = array_merge([
            'chat_id'    => $this->normalizeChatId($chatId),
            'photo'      => $photo,
            'caption'    => $caption,
            'parse_mode' => 'HTML',
        ], $extra);

        // A short retry protects image messages from transient Telegram connection
        // failures without changing the behavior of other bot actions.
        $response = $this->call('sendPhoto', $params) ?? $this->call('sendPhoto', $params);

        if ($response['ok'] ?? false) {
            $sizes = $response['result']['photo'] ?? [];
            $largest = is_array($sizes) && $sizes !== [] ? end($sizes) : null;
            $fileId = is_array($largest) ? ($largest['file_id'] ?? null) : null;

            if (is_string($fileId) && $fileId !== '') {
                Cache::forever($cacheKey, $fileId);
            }
        }

        return $response;
    }

    public function deleteMessage(string|int $chatId, int $messageId): ?array
    {
        return $this->call('deleteMessage', [
            'chat_id'    => $this->normalizeChatId($chatId),
            'message_id' => $messageId,
        ]);
    }

    public function forwardMessage(string|int $toChatId, string|int $fromChatId, int $messageId): ?array
    {
        return $this->call('forwardMessage', [
            'chat_id'      => $this->normalizeChatId($toChatId),
            'from_chat_id' => $this->normalizeChatId($fromChatId),
            'message_id'   => $messageId,
        ]);
    }

    public function getFile(string $fileId): ?array
    {
        return $this->call('getFile', ['file_id' => $fileId]);
    }

    public function getFileUrl(string $fileId): ?string
    {
        $result = $this->getFile($fileId);
        $filePath = $result['result']['file_path'] ?? null;
        if (!$filePath) return null;
        return "https://api.telegram.org/file/bot{$this->token}/{$filePath}";
    }

    /**
     * Download a Telegram file by file_id and return the raw bytes + content-type.
     * Returns null if the file cannot be fetched.
     */
    public function downloadFile(string $fileId): ?array
    {
        $url = $this->getFileUrl($fileId);
        if (!$url) return null;

        try {
            $response = Http::timeout(20)->get($url);
            if (!$response->successful()) return null;

            return [
                'body'        => $response->body(),
                'contentType' => $response->header('Content-Type') ?? 'application/octet-stream',
            ];
        } catch (\Throwable $e) {
            Log::error("Telegram file download failed", ['file_id' => $fileId, 'message' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Upload a local file as a photo to Telegram (multipart/form-data).
     */
    public function sendPhotoUpload(string|int $chatId, \Illuminate\Http\UploadedFile $file, string $caption = '', array $extra = []): ?array
    {
        try {
            $fields = array_merge([
                'chat_id'    => (string) $this->normalizeChatId($chatId),
                'caption'    => $caption,
                'parse_mode' => 'HTML',
            ], $extra);

            // reply_markup must be a JSON string in multipart requests
            if (isset($fields['reply_markup']) && is_array($fields['reply_markup'])) {
                $fields['reply_markup'] = json_encode($fields['reply_markup']);
            }

            $response = Http::timeout(30)
                ->attach('photo', file_get_contents($file->getRealPath()), $file->getClientOriginalName())
                ->post("{$this->apiBase}/sendPhoto", $fields);

            $json = $response->json();

            Log::info("Telegram [sendPhotoUpload] response", [
                'status'   => $response->status(),
                'response' => is_array($json) ? $json : $response->body(),
            ]);

            return is_array($json) ? $json : null;
        } catch (\Throwable $e) {
            Log::error("Telegram API call failed [sendPhotoUpload]", ['message' => $e->getMessage()]);
            return null;
        }
    }

    public function copyMessage(string|int $toChatId, string|int $fromChatId, int $messageId, array $extra = []): ?array
    {
        return $this->call('copyMessage', array_merge([
            'chat_id'      => $this->normalizeChatId($toChatId),
            'from_chat_id' => $this->normalizeChatId($fromChatId),
            'message_id'   => $messageId,
        ], $extra));
    }

    public function answerCallbackQuery(string $callbackQueryId, string $text = '', bool $showAlert = false): ?array
    {
        return $this->call('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text'              => $text,
            'show_alert'        => $showAlert,
        ]);
    }

    public function editMessageText(string|int $chatId, int $messageId, string $text, array $extra = []): ?array
    {
        return $this->call('editMessageText', array_merge([
            'chat_id'    => $this->normalizeChatId($chatId),
            'message_id' => $messageId,
            'text'       => $text,
            'parse_mode' => 'HTML',
        ], $extra));
    }

    public function getChatMember(string|int $chatId, string|int $userId): ?array
    {
        return $this->call('getChatMember', [
            'chat_id' => $this->normalizeChatId($chatId),
            'user_id' => $userId,
        ]);
    }

    public function getChat(string|int $chatId): ?array
    {
        return $this->call('getChat', [
            'chat_id' => $this->normalizeChatId($chatId),
        ]);
    }

    public function isUserMemberOfChannel(string|int $userId, string $channel = null): bool
    {
        $channel = $channel ?? config('telegram.required_channel');

        try {
            $result = $this->getChatMember($channel, $userId);

            if (!$result || !($result['ok'] ?? false) || !isset($result['result']['status'])) {
                return false;
            }

            return in_array($result['result']['status'], ['creator', 'administrator', 'member']);
        } catch (\Throwable $e) {
            Log::warning("Channel membership check failed for user {$userId}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Returns true if the bot has sufficient permissions to check channel membership.
     * Returns false if the API call itself is failing (e.g. bot not a channel admin).
     */
    public function isChatMemberCheckAvailable(string $channel = null): bool
    {
        $channel = $channel ?? config('telegram.required_channel');

        try {
            $result = $this->call('getChatMember', [
                'chat_id' => $channel,
                'user_id' => 0, // dummy — will fail with "user not found", NOT "inaccessible"
            ]);

            // "Bad Request: member list is inaccessible" → bot has no admin rights → check unavailable
            if (!$result) return false;

            $description = $result['description'] ?? '';
            if (str_contains($description, 'inaccessible')) return false;

            // Any other error (e.g. "user not found") means the API IS reachable
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function setWebhook(string $url, string $secret = ''): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'description' => 'Bot token is not configured in .env (TELEGRAM_BOT_TOKEN).'];
        }

        $params = ['url' => $url];
        if ($secret) {
            $params['secret_token'] = $secret;
        }

        $result = $this->call('setWebhook', $params);

        return $result ?? ['ok' => false, 'description' => 'No response from Telegram API. Check logs for details.'];
    }

    public function getWebhookInfo(): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'description' => 'Bot token is not configured.'];
        }

        $result = $this->call('getWebhookInfo', []);

        return $result ?? ['ok' => false, 'description' => 'No response from Telegram API.'];
    }

    public function deleteWebhook(): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'description' => 'Bot token is not configured.'];
        }

        $result = $this->call('deleteWebhook', []);

        return $result ?? ['ok' => false, 'description' => 'No response from Telegram API.'];
    }

    public function setMyCommands(array $commands, array $scope = ['type' => 'default']): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'description' => 'Bot token is not configured.'];
        }

        $result = $this->call('setMyCommands', [
            'commands' => $commands,
            'scope' => $scope,
        ]);

        return $result ?? ['ok' => false, 'description' => 'No response from Telegram API.'];
    }

    public function getMyCommands(array $scope = ['type' => 'default']): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'description' => 'Bot token is not configured.'];
        }

        $result = $this->call('getMyCommands', ['scope' => $scope]);

        return $result ?? ['ok' => false, 'description' => 'No response from Telegram API.'];
    }

    private function normalizeChatId(string|int $chatId): string|int
    {
        if (is_int($chatId)) {
            return $chatId;
        }

        $chatId = trim($chatId);

        if ($chatId === '' || str_starts_with($chatId, '@') || str_starts_with($chatId, '-') || is_numeric($chatId)) {
            return $chatId;
        }

        return '@' . $chatId;
    }

    private function call(string $method, array $params): ?array
    {
        try {
            $response = Http::timeout(8)
                ->connectTimeout(5)
                ->post("{$this->apiBase}/{$method}", $params);

            $json = $response->json();

            Log::info("Telegram [{$method}] response", [
                'status' => $response->status(),
                'endpoint' => "https://api.telegram.org/bot{BOT_TOKEN}/{$method}",
                'params' => array_diff_key($params, ['secret_token' => true]),
                'response' => is_array($json) ? $json : $response->body(),
            ]);

            if (!is_array($json)) {
                Log::error("Telegram [{$method}] non-JSON response: " . $response->body());
                return null;
            }

            if (!($json['ok'] ?? true)) {
                Log::warning("Telegram [{$method}] error: " . ($json['description'] ?? 'unknown'));
            }

            return $json;
        } catch (\Throwable $e) {
            Log::error("Telegram API call failed [{$method}]", [
                'message' => $e->getMessage(),
                'method' => $method,
                'class'  => get_class($e),
                'trace' => $e->getTraceAsString(),
            ]);
            return null;
        }
    }
}
