<?php

namespace App\Notifications\Channels;

use App\Contracts\Notifications\SmsChannelInterface;
use Illuminate\Notifications\Notification;

class SmsChannel
{
    public function __construct(
        private readonly SmsChannelInterface $sms,
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $phone = $notifiable->phone ?? null;
        if (! $phone || ! method_exists($notification, 'toSms')) {
            return;
        }

        $this->sms->send($phone, $notification->toSms($notifiable));
    }
}
