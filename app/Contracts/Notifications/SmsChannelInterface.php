<?php

namespace App\Contracts\Notifications;

interface SmsChannelInterface
{
    public function send(string $phoneNumber, string $message): void;
}
