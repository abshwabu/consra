<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReorderWbsItemsRequest;
use App\Http\Requests\Api\V1\RescheduleWbsItemRequest;
use App\Http\Requests\Api\V1\StoreWbsItemRequest;
use App\Http\Resources\WbsItemResource;
use App\Models\Project;
use App\Models\WbsItem;
use App\Services\CriticalPathService;
use App\Services\ProgressRollupService;
use App\Support\Api\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WbsItemController extends Controller
{
    public function __construct(
        private readonly CriticalPathService $cpm,
        private readonly ProgressRollupService $rollup,
    ) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $items = $project->wbsItems()->orderBy('sort_order')->get();

        return ApiResponse::success(WbsItemResource::collection($items));
    }

    public function store(StoreWbsItemRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('create', WbsItem::class);
        Gate::authorize('update', $project);

        $data = $request->validated();
        $isMilestone = ($data['is_milestone'] ?? false) || $data['node_type'] === WbsItem::TYPE_MILESTONE;
        $duration = $isMilestone ? 0 : ($data['duration_days'] ?? 1);

        $calendar = $project->effectiveCalendar();
        $start = ! empty($data['planned_start_date'])
            ? $calendar->nextWorkingDay(CarbonImmutable::parse($data['planned_start_date']))
            : null;
        $end = $start ? $calendar->calculateEndDate($start, $duration) : ($data['planned_end_date'] ?? null);

        $item = WbsItem::create([
            ...$data,
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'is_milestone' => $isMilestone,
            'duration_days' => $duration,
            'planned_start_date' => $start?->toDateString(),
            'planned_end_date' => $end instanceof CarbonImmutable ? $end->toDateString() : $end,
        ]);

        $this->rollup->recalculate($project);
        $this->cpm->calculate($project);

        return ApiResponse::success(new WbsItemResource($item->fresh()), 'WBS item created.', 201);
    }

    public function update(Request $request, Project $project, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('update', $wbsItem);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'progress_percent' => ['sometimes', 'numeric', 'between:0,100'],
            'budget_amount' => ['sometimes', 'numeric', 'min:0'],
            'effort_hours' => ['sometimes', 'numeric', 'min:0'],
            'status' => ['sometimes', 'in:not_started,in_progress,completed,on_hold,cancelled'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $wbsItem->update($data);
        $this->rollup->recalculate($project);

        return ApiResponse::success(new WbsItemResource($wbsItem->fresh()), 'WBS item updated.');
    }

    public function reschedule(RescheduleWbsItemRequest $request, Project $project, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('update', $wbsItem);

        $shiftedIds = $this->cpm->rescheduleTask(
            $wbsItem,
            CarbonImmutable::parse($request->string('planned_start_date')),
            $request->input('duration_days'),
        );

        $updatedItems = WbsItem::query()->whereIn('id', $shiftedIds)->get();

        return ApiResponse::success([
            'shifted_ids' => $shiftedIds,
            'items' => WbsItemResource::collection($updatedItems),
        ], 'Task rescheduled.');
    }

    public function reorder(ReorderWbsItemsRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);
        Gate::authorize('create', WbsItem::class);

        DB::transaction(function () use ($request, $project): void {
            foreach ($request->validated('items') as $row) {
                WbsItem::query()
                    ->where('project_id', $project->id)
                    ->where('id', $row['id'])
                    ->update([
                        'parent_id' => $row['parent_id'] ?? null,
                        'sort_order' => $row['sort_order'],
                    ]);
            }
        });

        $this->rollup->recalculate($project);

        return ApiResponse::success(
            WbsItemResource::collection($project->wbsItems()->orderBy('sort_order')->get()),
            'WBS reordered.'
        );
    }

    public function destroy(Project $project, WbsItem $wbsItem): JsonResponse
    {
        Gate::authorize('delete', $wbsItem);

        $wbsItem->delete();
        $this->rollup->recalculate($project);
        $this->cpm->calculate($project);

        return ApiResponse::success(message: 'WBS item deleted.');
    }
}
