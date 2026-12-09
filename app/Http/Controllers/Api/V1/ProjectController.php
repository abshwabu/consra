<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\TaskDependencyResource;
use App\Http\Resources\WbsItemResource;
use App\Models\Project;
use App\Services\CriticalPathService;
use App\Services\ProgressRollupService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Project::class);

        $projects = Project::query()
            ->with(['client', 'projectManager'])
            ->latest()
            ->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($projects, ProjectResource::class);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        Gate::authorize('create', Project::class);

        $project = Project::create($request->validated());

        return ApiResponse::success(new ProjectResource($project->load(['client', 'projectManager'])), 'Project created.', 201);
    }

    public function show(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success(new ProjectResource($project->load(['client', 'projectManager', 'members'])));
    }

    public function update(StoreProjectRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $project->update($request->validated());

        return ApiResponse::success(new ProjectResource($project->fresh(['client', 'projectManager'])), 'Project updated.');
    }

    public function destroy(Project $project): JsonResponse
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return ApiResponse::success(message: 'Project deleted.');
    }

    public function syncMember(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'project_role' => ['required', 'string', 'max:64'],
            'allocation_percent' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $project->members()->syncWithoutDetaching([
            $data['user_id'] => [
                'project_role' => $data['project_role'],
                'allocation_percent' => $data['allocation_percent'] ?? 100,
                'joined_at' => now()->toDateString(),
            ],
        ]);

        return ApiResponse::success(new ProjectResource($project->fresh('members')), 'Member assigned.');
    }

    public function gantt(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $items = $project->wbsItems()->orderBy('sort_order')->get();
        $dependencies = $project->dependencies()->get();
        $baseline = $project->baselines()->where('is_active', true)->with('items')->first();

        return ApiResponse::success([
            'project' => new ProjectResource($project),
            'items' => WbsItemResource::collection($items),
            'dependencies' => TaskDependencyResource::collection($dependencies),
            'baseline' => $baseline?->items->keyBy('wbs_item_id'),
        ]);
    }

    public function recalculateCriticalPath(Project $project, CriticalPathService $cpm): JsonResponse
    {
        Gate::authorize('update', $project);

        $summary = $cpm->calculate($project);

        return ApiResponse::success($summary, 'Critical path recalculated.');
    }

    public function recalculateProgress(Project $project, ProgressRollupService $rollup): JsonResponse
    {
        Gate::authorize('update', $project);

        $updated = $rollup->recalculate($project);

        return ApiResponse::success(new ProjectResource($updated), 'Progress rolled up.');
    }
}
