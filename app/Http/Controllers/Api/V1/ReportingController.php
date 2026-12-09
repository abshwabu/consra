<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Models\SavedReport;
use App\Services\ReportingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportingController extends Controller
{
    public function __construct(
        private readonly ReportingService $reportingService,
    ) {}

    public function projectHealth(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success(
            $this->reportingService->projectHealth($project, $request->input('as_of_date'))
        );
    }

    public function earnedValue(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success(
            $this->reportingService->earnedValue($project, $request->input('as_of_date'))
        );
    }

    public function executive(): JsonResponse
    {
        Gate::authorize('viewAny', Project::class);

        return ApiResponse::success($this->reportingService->executiveDashboard());
    }

    public function accountability(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Project::class);

        return ApiResponse::success(
            $this->reportingService->accountabilityReport(
                $request->filled('project_id') ? $request->integer('project_id') : null
            )
        );
    }

    public function indexRisks(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $risks = ProjectRisk::query()
            ->where('project_id', $project->id)
            ->orderByDesc('risk_score')
            ->get();

        return ApiResponse::success($risks);
    }

    public function storeRisk(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $validated = $request->validate([
            'wbs_item_id' => ['nullable', 'exists:wbs_items,id'],
            'risk_code' => ['required', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:schedule,cost,technical,safety,legal,external'],
            'description' => ['nullable', 'string'],
            'probability' => ['required', 'integer', 'min:1', 'max:5'],
            'impact' => ['required', 'integer', 'min:1', 'max:5'],
            'status' => ['nullable', 'in:identified,mitigating,monitoring,closed,occurred'],
            'mitigation_plan' => ['nullable', 'string'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'identified_date' => ['nullable', 'date'],
            'review_date' => ['nullable', 'date'],
        ]);

        $risk = ProjectRisk::create([
            ...$validated,
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'created_by' => $request->user()->id,
        ]);

        return ApiResponse::success($risk, 'Risk recorded.', 201);
    }

    public function storeSavedReport(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Project::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'report_type' => ['required', 'in:project_health,evm,executive,accountability,risk_register'],
            'filters' => ['nullable', 'array'],
            'format' => ['required', 'in:pdf,xlsx'],
            'schedule_frequency' => ['nullable', 'in:none,daily,weekly,monthly'],
            'recipients' => ['nullable', 'array'],
            'recipients.*' => ['email'],
        ]);

        $report = SavedReport::create([
            ...$validated,
            'company_id' => $request->user()->company_id,
            'schedule_frequency' => $validated['schedule_frequency'] ?? 'none',
            'created_by' => $request->user()->id,
        ]);

        return ApiResponse::success($report, 'Saved report created.', 201);
    }

    public function exportSavedReport(SavedReport $savedReport): BinaryFileResponse
    {
        Gate::authorize('viewAny', Project::class);

        $path = $this->reportingService->exportReportFile($savedReport);

        return response()->download($path);
    }

    public function runScheduledReports(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Project::class);

        $sent = $this->reportingService->runScheduledReports($request->user()->company_id);

        return ApiResponse::success(['emails_sent' => $sent], 'Scheduled reports executed.');
    }

    public function clientPortal(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success($this->reportingService->clientPortal($project));
    }
}
