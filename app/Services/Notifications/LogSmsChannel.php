<?php

namespace App\Services\Notifications;

use App\Contracts\Notifications\SmsChannelInterface;
use Illuminate\Support\Facades\Log;

class LogSmsChannel implements SmsChannelInterface
{
    public function send(string $phoneNumber, string $message): void
    {
        Log::info('SMS notification dispatched', [
            'to' => $phoneNumber,
            'message' => $message,
        ]);
    }
}
