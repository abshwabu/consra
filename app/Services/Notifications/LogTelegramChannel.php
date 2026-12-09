<?php

namespace App\Services\Notifications;

use App\Contracts\Notifications\TelegramChannelInterface;
use Illuminate\Support\Facades\Log;

class LogTelegramChannel implements TelegramChannelInterface
{
    public function send(string $chatId, string $message): void
    {
        Log::info('Telegram notification dispatched', [
            'chat_id' => $chatId,
            'message' => $message,
        ]);
    }
}
