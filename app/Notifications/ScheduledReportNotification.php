<?php

namespace App\Notifications;

use App\Models\SavedReport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ScheduledReportNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly SavedReport $report,
        public readonly string $filePath,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("Scheduled Report: {$this->report->name}")
            ->line("Attached is your scheduled {$this->report->report_type} report ({$this->report->format}).")
            ->attach($this->filePath);
    }
}
