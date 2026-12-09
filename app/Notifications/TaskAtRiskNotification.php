<?php

namespace App\Notifications;

use App\Models\WbsItem;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Channels\TelegramChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaskAtRiskNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly WbsItem $task,
        public readonly string $riskReason = 'Approaching due date with low progress',
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database', 'mail'];

        if (! empty($notifiable->phone)) {
            $channels[] = SmsChannel::class;
        }

        if (! empty($notifiable->telegram_chat_id)) {
            $channels[] = TelegramChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject("At-Risk Task: {$this->task->title}")
            ->line("Task \"{$this->task->title}\" is flagged as at-risk: {$this->riskReason}.")
            ->line("Current progress: {$this->task->progress_percent}%");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'task_at_risk',
            'wbs_item_id' => $this->task->id,
            'project_id' => $this->task->project_id,
            'title' => $this->task->title,
            'risk_reason' => $this->riskReason,
            'due_date' => ($this->task->due_date ?? $this->task->planned_end_date)?->toDateString(),
        ];
    }

    public function toSms(object $notifiable): string
    {
        return "[Consra ERP] At-risk task: {$this->task->title} ({$this->riskReason}).";
    }

    public function toTelegram(object $notifiable): string
    {
        return "At-Risk Task: *{$this->task->title}* — {$this->riskReason}";
    }
}
