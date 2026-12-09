<?php

namespace App\Notifications\Channels;

use App\Contracts\Notifications\TelegramChannelInterface;
use Illuminate\Notifications\Notification;

class TelegramChannel
{
    public function __construct(
        private readonly TelegramChannelInterface $telegram,
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $chatId = $notifiable->telegram_chat_id ?? null;
        if (! $chatId || ! method_exists($notification, 'toTelegram')) {
            return;
        }

        $this->telegram->send($chatId, $notification->toTelegram($notifiable));
    }
}
