<?php

namespace App\Contracts\Notifications;

interface TelegramChannelInterface
{
    public function send(string $chatId, string $message): void;
}
