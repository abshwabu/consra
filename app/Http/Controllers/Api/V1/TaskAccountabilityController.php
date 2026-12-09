<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AssignTaskRequest;
use App\Http\Requests\Api\V1\LogTimeRequest;
use App\Http\Requests\Api\V1\ReassignTaskRequest;
use App\Http\Requests\Api\V1\ReportBlockerRequest;
use App\Http\Resources\TaskBlockerResource;
use App\Http\Resources\TaskTimeLogResource;
use App\Http\Resources\WbsItemResource;
use App\Models\Crew;
use App\Models\Subcontractor;
use App\Models\TaskBlocker;
use App\Models\User;
use App\Models\WbsItem;
use App\Services\TaskAssignmentService;
use App\Services\WorkloadService;
use App\Support\Api\ApiResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskAccountabilityController extends Controller
{
    public function __construct(
        private readonly TaskAssignmentService $assignmentService,
        private readonly WorkloadService $workloadService,
    ) {}

    public function myTasks(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', WbsItem::class);

        $userId = $request->integer('assignee_id') ?: $request->user()->id;

        $query = WbsItem::query()
            ->whereIn('node_type', [WbsItem::TYPE_TASK, WbsItem::TYPE_MILESTONE])
            ->where(function ($q) use ($userId): void {
                $q->where('assigned_to', $userId)
                    ->orWhereHas('activeAssignments', function ($aq) use ($userId): void {
                        $aq->where('assignee_type', User::class)
                            ->where('assignee_id', $userId);
                    });
            })
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->string('priority')))
            ->when($request->boolean('overdue_only'), function ($q): void {
                $today = now()->toDateString();
                $q->whereNotIn('status', ['done', 'completed', 'cancelled'])
                    ->whereRaw('COALESCE(due_date, planned_end_date) < ?', [$today]);
            })
            ->orderByRaw('COALESCE(due_date, planned_end_date) ASC');

        return ApiResponse::paginated($query->paginate($request->integer('per_page', 25)), WbsItemResource::class);
    }

    public function workload(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', WbsItem::class);

        $summary = $this->workloadService->summary($request->filled('project_id') ? $request->integer('project_id') : null);

        return ApiResponse::success($summary);
    }

    public function accountability(WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('view', $wbsItem);

        return ApiResponse::success($this->assignmentService->accountabilitySummary($wbsItem));
    }

    public function assign(AssignTaskRequest $request, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('update', $wbsItem);

        $assignee = $this->resolveAssignee($request->string('assignee_kind')->toString(), $request->integer('assignee_id'));

        $assignment = $this->assignmentService->assign(
            $wbsItem,
            $assignee,
            $request->string('raci_role')->toString(),
            $request->user(),
            (float) $request->input('allocated_hours', 0),
            $request->input('reason'),
        );

        return ApiResponse::success($assignment, 'Task assigned.', 201);
    }

    public function reassign(ReassignTaskRequest $request, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('update', $wbsItem);

        $from = $request->filled('from_assignee_kind') && $request->filled('from_assignee_id')
            ? $this->resolveAssignee($request->string('from_assignee_kind')->toString(), $request->integer('from_assignee_id'))
            : null;

        $to = $this->resolveAssignee($request->string('to_assignee_kind')->toString(), $request->integer('to_assignee_id'));

        $assignment = $this->assignmentService->reassign(
            $wbsItem,
            $request->string('raci_role')->toString(),
            $from,
            $to,
            $request->user(),
            $request->input('reason'),
            (float) $request->input('allocated_hours', 0),
        );

        return ApiResponse::success($assignment, 'Task reassigned.');
    }

    public function approve(Request $request, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('update', $wbsItem);

        $updated = $this->assignmentService->approveTask($wbsItem, $request->user());

        return ApiResponse::success(new WbsItemResource($updated), 'Task approved.');
    }

    public function reportBlocker(ReportBlockerRequest $request, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('update', $wbsItem);

        $owner = $request->filled('owner_id') ? User::query()->find($request->integer('owner_id')) : null;
        $blocker = $this->assignmentService->reportBlocker($wbsItem, $request->string('reason')->toString(), $request->user(), $owner);

        return ApiResponse::success(new TaskBlockerResource($blocker), 'Blocker reported.', 201);
    }

    public function resolveBlocker(Request $request, TaskBlocker $blocker): JsonResponse
    {
        Gate::authorize('update', $blocker->wbsItem);

        $resolved = $this->assignmentService->resolveBlocker($blocker, $request->user(), $request->input('resolution_notes'));

        return ApiResponse::success(new TaskBlockerResource($resolved), 'Blocker resolved.');
    }

    public function logTime(LogTimeRequest $request, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('view', $wbsItem);

        $log = $this->assignmentService->logTimeAndProgress(
            $wbsItem,
            $request->user(),
            (float) $request->input('hours_logged'),
            $request->string('work_date')->toString(),
            $request->filled('progress_percent_after') ? (float) $request->input('progress_percent_after') : null,
            $request->input('notes'),
            $request->file('photo'),
        );

        return ApiResponse::success(new TaskTimeLogResource($log), 'Time and progress logged.', 201);
    }

    private function resolveAssignee(string $kind, int $id): Model
    {
        return match ($kind) {
            'user' => User::query()->findOrFail($id),
            'subcontractor' => Subcontractor::query()->findOrFail($id),
            'crew' => Crew::query()->findOrFail($id),
        };
    }
}
