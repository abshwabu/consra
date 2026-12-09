<?php

namespace App\Notifications;

use App\Models\EquipmentMaintenanceSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EquipmentMaintenanceDueNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly EquipmentMaintenanceSchedule $schedule,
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
        $equip = $this->schedule->equipment;

        return (new MailMessage())
            ->subject("Maintenance Overdue: {$equip->name} ({$equip->code})")
            ->line("Scheduled maintenance \"{$this->schedule->title}\" for {$equip->name} is overdue.")
            ->line("Current hours: {$equip->current_hours}");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'equipment_maintenance_overdue',
            'schedule_id' => $this->schedule->id,
            'equipment_id' => $this->schedule->equipment_id,
            'title' => $this->schedule->title,
            'next_due_date' => $this->schedule->next_due_date?->toDateString(),
            'next_due_hours' => $this->schedule->next_due_hours,
        ];
    }
}
