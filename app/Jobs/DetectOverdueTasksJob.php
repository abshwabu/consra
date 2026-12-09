<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\TaskAssignment;
use App\Models\User;
use App\Models\WbsItem;
use App\Notifications\TaskAtRiskNotification;
use App\Notifications\TaskOverdueNotification;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DetectOverdueTasksJob implements ShouldQueue
{
    use Queueable;

    public function handle(TenantContext $tenantContext): void
    {
        $today = now()->startOfDay();
        $atRiskHorizon = $today->copy()->addDays(2);

        Company::query()->where('is_active', true)->each(function (Company $company) use ($tenantContext, $today, $atRiskHorizon): void {
            $tenantContext->runAs($company->id, function () use ($today, $atRiskHorizon): void {
                $tasks = WbsItem::query()
                    ->whereIn('node_type', [WbsItem::TYPE_TASK, WbsItem::TYPE_MILESTONE])
                    ->whereNotIn('status', ['done', 'completed', 'cancelled'])
                    ->with(['activeAssignments.assignee'])
                    ->get();

                foreach ($tasks as $task) {
                    $dueDate = $task->due_date ?? $task->planned_end_date;

                    if ($dueDate !== null && $dueDate->lt($today)) {
                        $this->notifyOwners($task, new TaskOverdueNotification($task));

                        continue;
                    }

                    if ($task->status === 'blocked') {
                        $this->notifyOwners($task, new TaskAtRiskNotification($task, 'Task is currently blocked'));

                        continue;
                    }

                    if ($dueDate !== null && $dueDate->betweenIncluded($today, $atRiskHorizon) && (float) $task->progress_percent < 75) {
                        $this->notifyOwners($task, new TaskAtRiskNotification($task, 'Due within 48h with < 75% progress'));
                    }
                }
            });
        });
    }

    private function notifyOwners(WbsItem $task, object $notification): void
    {
        $recipients = $task->activeAssignments
            ->whereIn('raci_role', ['R', 'A'])
            ->map(fn (TaskAssignment $a) => $a->assignee)
            ->filter(fn ($assignee) => $assignee instanceof User)
            ->unique('id');

        if ($recipients->isEmpty() && $task->assignee) {
            $recipients = collect([$task->assignee]);
        }

        foreach ($recipients as $user) {
            $user->notify($notification);
        }
    }
}
