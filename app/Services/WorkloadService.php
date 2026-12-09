<?php

namespace App\Services;

use App\Models\TaskAssignment;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

class WorkloadService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Compute workload metrics per user in the active company (optionally filtered by project).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function summary(?int $projectId = null): Collection
    {
        $companyId = $this->tenantContext->getCompanyId();

        $users = User::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $assignments = TaskAssignment::query()
            ->with('wbsItem')
            ->where('assignee_type', User::class)
            ->where('is_active', true)
            ->when($projectId !== null, fn ($q) => $q->whereHas('wbsItem', fn ($wq) => $wq->where('project_id', $projectId)))
            ->get()
            ->groupBy('assignee_id');

        $timeLogs = TaskTimeLog::query()
            ->when($projectId !== null, fn ($q) => $q->whereHas('wbsItem', fn ($wq) => $wq->where('project_id', $projectId)))
            ->get()
            ->groupBy('user_id');

        $today = now()->startOfDay();

        return $users->map(function (User $user) use ($assignments, $timeLogs, $today): array {
            $userAssignments = $assignments->get($user->id, collect());
            $uniqueTasks = $userAssignments->pluck('wbsItem')->filter()->unique('id');

            $overdueCount = $uniqueTasks->filter(function ($task) use ($today): bool {
                $due = $task->due_date ?? $task->planned_end_date;

                return $due !== null
                    && $due->lt($today)
                    && ! in_array($task->status, ['done', 'completed', 'cancelled'], true);
            })->count();

            $blockedCount = $uniqueTasks->where('status', 'blocked')->count();
            $hoursPlanned = (float) $userAssignments->sum('allocated_hours');
            $hoursLogged = (float) ($timeLogs->get($user->id, collect())->sum('hours_logged'));

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'job_title' => $user->job_title,
                'assigned_tasks_count' => $uniqueTasks->count(),
                'overdue_tasks_count' => $overdueCount,
                'blocked_tasks_count' => $blockedCount,
                'hours_planned' => round($hoursPlanned, 2),
                'hours_logged' => round($hoursLogged, 2),
            ];
        })->values();
    }
}
