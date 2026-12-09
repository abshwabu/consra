<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApprovalRequestResource;
use App\Http\Resources\ProjectBudgetResource;
use App\Models\BudgetChangeRequest;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Services\BudgetService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BudgetController extends Controller
{
    public function __construct(
        private readonly BudgetService $budgetService,
    ) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $budgets = ProjectBudget::query()
            ->where('project_id', $project->id)
            ->with('lines')
            ->orderByDesc('version')
            ->get();

        return ApiResponse::success(ProjectBudgetResource::collection($budgets));
    }

    public function createFromBoq(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', ProjectBudget::class);
        Gate::authorize('update', $project);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contingency_amount' => ['sometimes', 'numeric', 'min:0'],
            'reserve_amount' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $budget = $this->budgetService->createFromBoq(
            $project,
            $request->user(),
            $data['name'],
            (float) ($data['contingency_amount'] ?? 0),
            (float) ($data['reserve_amount'] ?? 0),
            $data['notes'] ?? null,
        );

        return ApiResponse::success(new ProjectBudgetResource($budget), 'Draft budget created.', 201);
    }

    public function approve(Request $request, Project $project, ProjectBudget $projectBudget): JsonResponse
    {
        Gate::authorize('update', $projectBudget);

        $approved = $this->budgetService->approveBudget($projectBudget, $request->user());

        return ApiResponse::success(new ProjectBudgetResource($approved), 'Budget approved.');
    }

    public function variance(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success($this->budgetService->varianceReport($project));
    }

    public function postCommitment(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', ProjectBudget::class);
        Gate::authorize('update', $project);

        $data = $request->validate([
            'budget_line_id' => ['nullable', 'integer', 'exists:budget_lines,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'type' => ['required', 'in:po,subcontract,other'],
            'reference_number' => ['required', 'string', 'max:64'],
            'vendor_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'committed_date' => ['sometimes', 'date'],
        ]);

        $commitment = $this->budgetService->postCommitment($project, $data);

        return ApiResponse::success($commitment, 'Commitment posted.', 201);
    }

    public function postActual(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', ProjectBudget::class);
        Gate::authorize('update', $project);

        $data = $request->validate([
            'budget_line_id' => ['nullable', 'integer', 'exists:budget_lines,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'commitment_id' => ['nullable', 'integer', 'exists:cost_commitments,id'],
            'source_type' => ['required', 'in:expense,invoice,payroll,material_issue,other'],
            'reference_number' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'incurred_date' => ['sometimes', 'date'],
        ]);

        $actual = $this->budgetService->postActual($project, $request->user(), $data);

        return ApiResponse::success($actual, 'Actual cost posted.', 201);
    }

    public function storeChangeRequest(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', BudgetChangeRequest::class);

        $data = $request->validate([
            'project_budget_id' => ['required', 'integer', 'exists:project_budgets,id'],
            'budget_line_id' => ['nullable', 'integer', 'exists:budget_lines,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'reference_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'reason' => ['nullable', 'string'],
            'amount_delta' => ['required', 'numeric'],
        ]);

        $bcr = BudgetChangeRequest::create([
            ...$data,
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'requested_by' => $request->user()->id,
            'currency' => $project->currency ?? 'ETB',
            'approval_status' => 'draft',
        ]);

        return ApiResponse::success($bcr, 'Budget change request created.', 201);
    }

    public function submitChangeRequest(Request $request, BudgetChangeRequest $budgetChangeRequest): JsonResponse
    {
        Gate::authorize('update', $budgetChangeRequest);

        $approvalRequest = $budgetChangeRequest->submitForApproval($request->user(), $request->input('notes'));

        return ApiResponse::success(new ApprovalRequestResource($approvalRequest), 'Submitted for approval.', 201);
    }
}
