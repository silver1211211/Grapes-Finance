<?php

namespace App\Jobs;

use App\Services\BotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProcessTelegramUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public readonly array $update) {}

    public function handle(BotService $botService): void
    {
        Log::info('Queue: processing update', [
            'update_id'    => $this->update['update_id'] ?? null,
            'message_text' => $this->update['message']['text'] ?? null,
            'chat_id'      => $this->update['message']['chat']['id'] ?? $this->update['callback_query']['message']['chat']['id'] ?? null,
        ]);

        $botService->handleUpdate($this->update);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Queue: update processing failed', [
            'update_id' => $this->update['update_id'] ?? null,
            'message'   => $e->getMessage(),
            'class'     => get_class($e),
            'file'      => $e->getFile() . ':' . $e->getLine(),
        ]);
    }
}
