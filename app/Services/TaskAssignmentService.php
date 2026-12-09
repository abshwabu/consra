<?php

namespace App\Services;

use App\Models\Crew;
use App\Models\Subcontractor;
use App\Models\TaskAssignment;
use App\Models\TaskAssignmentHistory;
use App\Models\TaskBlocker;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Models\WbsItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TaskAssignmentService
{
    public function __construct(
        private readonly ProgressRollupService $rollupService,
    ) {}

    public function assign(
        WbsItem $task,
        Model $assignee,
        string $raciRole,
        User $actor,
        float $allocatedHours = 0,
        ?string $reason = null,
    ): TaskAssignment {
        $this->validateAssigneeAndRole($task, $assignee, $raciRole);

        return DB::transaction(function () use ($task, $assignee, $raciRole, $actor, $allocatedHours, $reason): TaskAssignment {
            $existing = TaskAssignment::query()
                ->where('wbs_item_id', $task->id)
                ->where('raci_role', $raciRole)
                ->where('assignee_type', $assignee->getMorphClass())
                ->where('assignee_id', $assignee->getKey())
                ->where('is_active', true)
                ->first();

            if ($existing) {
                $existing->update(['allocated_hours' => $allocatedHours]);

                return $existing;
            }

            $assignment = TaskAssignment::create([
                'company_id' => $task->company_id,
                'wbs_item_id' => $task->id,
                'assignee_type' => $assignee->getMorphClass(),
                'assignee_id' => $assignee->getKey(),
                'raci_role' => $raciRole,
                'allocated_hours' => $allocatedHours,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
                'is_active' => true,
            ]);

            TaskAssignmentHistory::create([
                'company_id' => $task->company_id,
                'wbs_item_id' => $task->id,
                'raci_role' => $raciRole,
                'from_assignee_type' => null,
                'from_assignee_id' => null,
                'to_assignee_type' => $assignee->getMorphClass(),
                'to_assignee_id' => $assignee->getKey(),
                'changed_by' => $actor->id,
                'reason' => $reason ?? 'Initial assignment',
                'changed_at' => now(),
            ]);

            if ($raciRole === 'R' && $assignee instanceof User) {
                $task->update(['assigned_to' => $assignee->id]);
            }

            return $assignment->load('assignee');
        });
    }

    public function reassign(
        WbsItem $task,
        string $raciRole,
        ?Model $fromAssignee,
        Model $toAssignee,
        User $actor,
        ?string $reason = null,
        float $allocatedHours = 0,
    ): TaskAssignment {
        $this->validateAssigneeAndRole($task, $toAssignee, $raciRole);

        return DB::transaction(function () use ($task, $raciRole, $fromAssignee, $toAssignee, $actor, $reason, $allocatedHours): TaskAssignment {
            $prevQuery = TaskAssignment::query()
                ->where('wbs_item_id', $task->id)
                ->where('raci_role', $raciRole)
                ->where('is_active', true);

            if ($fromAssignee) {
                $prevQuery->where('assignee_type', $fromAssignee->getMorphClass())
                    ->where('assignee_id', $fromAssignee->getKey());
            }

            $previous = $prevQuery->first();

            if ($previous) {
                $previous->update([
                    'is_active' => false,
                    'unassigned_at' => now(),
                ]);
            }

            $newAssignment = TaskAssignment::create([
                'company_id' => $task->company_id,
                'wbs_item_id' => $task->id,
                'assignee_type' => $toAssignee->getMorphClass(),
                'assignee_id' => $toAssignee->getKey(),
                'raci_role' => $raciRole,
                'allocated_hours' => $allocatedHours ?: ($previous?->allocated_hours ?? 0),
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
                'is_active' => true,
            ]);

            TaskAssignmentHistory::create([
                'company_id' => $task->company_id,
                'wbs_item_id' => $task->id,
                'raci_role' => $raciRole,
                'from_assignee_type' => $previous?->assignee_type ?? $fromAssignee?->getMorphClass(),
                'from_assignee_id' => $previous?->assignee_id ?? $fromAssignee?->getKey(),
                'to_assignee_type' => $toAssignee->getMorphClass(),
                'to_assignee_id' => $toAssignee->getKey(),
                'changed_by' => $actor->id,
                'reason' => $reason ?? 'Reassigned',
                'changed_at' => now(),
            ]);

            if ($raciRole === 'R' && $toAssignee instanceof User) {
                $task->update(['assigned_to' => $toAssignee->id]);
            }

            return $newAssignment->load('assignee');
        });
    }

    public function reportBlocker(WbsItem $task, string $reason, User $reporter, ?User $owner = null): TaskBlocker
    {
        return DB::transaction(function () use ($task, $reason, $reporter, $owner): TaskBlocker {
            $blocker = TaskBlocker::create([
                'company_id' => $task->company_id,
                'wbs_item_id' => $task->id,
                'owner_id' => $owner?->id ?? $reporter->id,
                'reported_by' => $reporter->id,
                'reason' => $reason,
                'status' => 'open',
            ]);

            $task->update([
                'status' => 'blocked',
                'blocked_reason' => $reason,
            ]);

            return $blocker->load(['owner', 'reporter']);
        });
    }

    public function resolveBlocker(TaskBlocker $blocker, User $resolver, ?string $resolutionNotes = null): TaskBlocker
    {
        return DB::transaction(function () use ($blocker, $resolver, $resolutionNotes): TaskBlocker {
            $blocker->update([
                'status' => 'resolved',
                'resolved_by' => $resolver->id,
                'resolved_at' => now(),
                'resolution_notes' => $resolutionNotes,
            ]);

            $task = $blocker->wbsItem;
            $remainingOpen = TaskBlocker::query()
                ->where('wbs_item_id', $task->id)
                ->where('status', 'open')
                ->exists();

            if (! $remainingOpen && $task->status === 'blocked') {
                $task->update([
                    'status' => 'in_progress',
                    'blocked_reason' => null,
                ]);
            }

            return $blocker->fresh(['owner', 'resolver']);
        });
    }

    public function logTimeAndProgress(
        WbsItem $task,
        User $user,
        float $hoursLogged,
        string $workDate,
        ?float $progressPercent = null,
        ?string $notes = null,
        ?UploadedFile $photo = null,
    ): TaskTimeLog {
        return DB::transaction(function () use ($task, $user, $hoursLogged, $workDate, $progressPercent, $notes, $photo): TaskTimeLog {
            $log = TaskTimeLog::create([
                'company_id' => $task->company_id,
                'wbs_item_id' => $task->id,
                'user_id' => $user->id,
                'work_date' => $workDate,
                'hours_logged' => $hoursLogged,
                'progress_percent_after' => $progressPercent,
                'notes' => $notes,
            ]);

            if ($photo !== null) {
                $log->attachFile($photo, 'evidence');
            }

            if ($progressPercent !== null) {
                $status = $task->status;
                if ($progressPercent >= 100 && ! in_array($status, ['done', 'completed'], true)) {
                    $status = 'in_review';
                } elseif ($progressPercent > 0 && $status === 'not_started') {
                    $status = 'in_progress';
                }

                $task->update([
                    'progress_percent' => $progressPercent,
                    'status' => $status,
                ]);

                $this->rollupService->recalculate($task->project);
            }

            return $log->load('attachments');
        });
    }

    public function approveTask(WbsItem $task, User $approver): WbsItem
    {
        $task->update([
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'status' => 'done',
            'progress_percent' => 100,
        ]);

        $this->rollupService->recalculate($task->project);

        return $task->fresh(['approver']);
    }

    /**
     * Full accountability summary for a task: RACI, approver, blockers, and ownership history.
     *
     * @return array<string, mixed>
     */
    public function accountabilitySummary(WbsItem $task): array
    {
        $task->loadMissing([
            'activeAssignments.assignee',
            'assignmentHistories.fromAssignee',
            'assignmentHistories.toAssignee',
            'assignmentHistories.actor',
            'approver',
            'blockers.owner',
        ]);

        $byRole = $task->activeAssignments->groupBy('raci_role');
        $formatAssignees = fn (string $role) => ($byRole->get($role) ?? collect())->map(fn (TaskAssignment $a) => [
            'assignment_id' => $a->id,
            'assignee_type' => class_basename($a->assignee_type),
            'assignee_id' => $a->assignee_id,
            'name' => $a->assignee?->name,
            'allocated_hours' => (float) $a->allocated_hours,
        ])->values();

        return [
            'wbs_item_id' => $task->id,
            'title' => $task->title,
            'status' => $task->status,
            'priority' => $task->priority,
            'due_date' => ($task->due_date ?? $task->planned_end_date)?->toDateString(),
            'raci' => [
                'R' => $formatAssignees('R'),
                'A' => $formatAssignees('A'),
                'C' => $formatAssignees('C'),
                'I' => $formatAssignees('I'),
            ],
            'approved_by' => $task->approver ? [
                'id' => $task->approver->id,
                'name' => $task->approver->name,
                'approved_at' => $task->approved_at?->toIso8601String(),
            ] : null,
            'blockers' => $task->blockers->map(fn (TaskBlocker $b) => [
                'id' => $b->id,
                'reason' => $b->reason,
                'status' => $b->status,
                'owner' => $b->owner?->name,
                'resolved_at' => $b->resolved_at?->toIso8601String(),
            ])->values(),
            'ownership_history' => $task->assignmentHistories->map(fn (TaskAssignmentHistory $h) => [
                'id' => $h->id,
                'raci_role' => $h->raci_role,
                'from' => $h->fromAssignee?->name,
                'from_type' => $h->from_assignee_type ? class_basename($h->from_assignee_type) : null,
                'to' => $h->toAssignee?->name,
                'to_type' => $h->to_assignee_type ? class_basename($h->to_assignee_type) : null,
                'changed_by' => $h->actor?->name,
                'reason' => $h->reason,
                'changed_at' => $h->changed_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function validateAssigneeAndRole(WbsItem $task, Model $assignee, string $raciRole): void
    {
        if (! in_array($raciRole, TaskAssignment::RACI_ROLES, true)) {
            throw new InvalidArgumentException("Invalid RACI role: {$raciRole}");
        }

        if (! ($assignee instanceof User || $assignee instanceof Subcontractor || $assignee instanceof Crew)) {
            throw new InvalidArgumentException('Assignee must be a User, Subcontractor, or Crew.');
        }

        if ((int) $assignee->getAttribute('company_id') !== (int) $task->company_id) {
            throw new InvalidArgumentException('Assignee must belong to the same company as the task.');
        }
    }
}
