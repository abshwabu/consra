<?php

namespace App\Notifications;

use App\Models\WbsItem;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Channels\TelegramChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaskOverdueNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly WbsItem $task,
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
        $due = ($this->task->due_date ?? $this->task->planned_end_date)?->toDateString() ?? 'N/A';

        return (new MailMessage())
            ->subject("Overdue Task: {$this->task->title}")
            ->line("Task \"{$this->task->title}\" was due on {$due} and is currently {$this->task->status}.")
            ->line("Progress: {$this->task->progress_percent}%");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'task_overdue',
            'wbs_item_id' => $this->task->id,
            'project_id' => $this->task->project_id,
            'title' => $this->task->title,
            'due_date' => ($this->task->due_date ?? $this->task->planned_end_date)?->toDateString(),
            'status' => $this->task->status,
        ];
    }

    public function toSms(object $notifiable): string
    {
        return "[Consra ERP] Overdue task: {$this->task->title} (status: {$this->task->status}).";
    }

    public function toTelegram(object $notifiable): string
    {
        return "Overdue Task: *{$this->task->title}* (Progress: {$this->task->progress_percent}%)";
    }
}
