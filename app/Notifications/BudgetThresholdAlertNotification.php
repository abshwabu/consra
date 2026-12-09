<?php

namespace App\Notifications;

use App\Models\BudgetAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BudgetThresholdAlertNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly BudgetAlert $alert,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Budget Alert (' . strtoupper($this->alert->level) . ')')
            ->line($this->alert->message)
            ->line("Utilization: {$this->alert->utilization_percent}%");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'budget_threshold_alert',
            'budget_alert_id' => $this->alert->id,
            'project_id' => $this->alert->project_id,
            'budget_line_id' => $this->alert->budget_line_id,
            'level' => $this->alert->level,
            'utilization_percent' => (float) $this->alert->utilization_percent,
            'message' => $this->alert->message,
        ];
    }
}
