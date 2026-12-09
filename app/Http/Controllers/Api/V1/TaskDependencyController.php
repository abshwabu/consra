<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTaskDependencyRequest;
use App\Http\Resources\TaskDependencyResource;
use App\Models\Project;
use App\Models\TaskDependency;
use App\Models\WbsItem;
use App\Services\CriticalPathService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TaskDependencyController extends Controller
{
    public function __construct(
        private readonly CriticalPathService $cpm,
    ) {}

    public function store(StoreTaskDependencyRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);
        Gate::authorize('create', WbsItem::class);

        $pred = WbsItem::query()->where('project_id', $project->id)->findOrFail($request->integer('predecessor_id'));
        $succ = WbsItem::query()->where('project_id', $project->id)->findOrFail($request->integer('successor_id'));

        $dependency = $this->cpm->addDependency(
            $project,
            $pred,
            $succ,
            $request->string('type')->toString(),
            $request->integer('lag_days', 0),
        );

        $this->cpm->calculate($project);

        return ApiResponse::success(new TaskDependencyResource($dependency), 'Dependency created.', 201);
    }

    public function destroy(Project $project, TaskDependency $taskDependency): JsonResponse
    {
        Gate::authorize('update', $project);

        $taskDependency->delete();
        $this->cpm->calculate($project);

        return ApiResponse::success(message: 'Dependency removed.');
    }
}
