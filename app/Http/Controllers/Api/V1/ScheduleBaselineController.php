<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBaselineRequest;
use App\Http\Resources\ScheduleBaselineResource;
use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Services\BaselineService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ScheduleBaselineController extends Controller
{
    public function __construct(
        private readonly BaselineService $baselineService,
    ) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $baselines = $project->baselines()->with('items')->get();

        return ApiResponse::success(ScheduleBaselineResource::collection($baselines));
    }

    public function store(StoreBaselineRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('create', ScheduleBaseline::class);
        Gate::authorize('update', $project);

        $baseline = $this->baselineService->capture(
            $project,
            $request->user(),
            $request->string('name')->toString(),
            $request->input('notes'),
        );

        return ApiResponse::success(new ScheduleBaselineResource($baseline), 'Baseline captured.', 201);
    }

    public function compare(Project $project, ScheduleBaseline $scheduleBaseline): JsonResponse
    {
        Gate::authorize('view', $scheduleBaseline);

        $comparison = $this->baselineService->compare($scheduleBaseline);

        return ApiResponse::success([
            'baseline' => new ScheduleBaselineResource($scheduleBaseline),
            'comparison' => $comparison,
        ]);
    }
}
