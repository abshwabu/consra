<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChangeOrder;
use App\Models\DailySiteReport;
use App\Models\Inspection;
use App\Models\MeetingActionItem;
use App\Models\MeetingMinute;
use App\Models\NonConformanceReport;
use App\Models\PermitToWork;
use App\Models\Project;
use App\Models\Rfi;
use App\Models\SafetyIncident;
use App\Models\SnagItem;
use App\Models\Submittal;
use App\Services\SiteOperationsService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SiteOperationsController extends Controller
{
    public function __construct(
        private readonly SiteOperationsService $siteOps,
    ) {}

    public function storeDailyReport(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'report_date' => ['required', 'date'],
            'weather' => ['required', 'in:sunny,cloudy,rainy,windy'],
            'workforce_count' => ['required', 'integer', 'min:0'],
            'equipment_summary' => ['nullable', 'array'],
            'work_done' => ['required', 'string'],
            'materials_used' => ['nullable', 'array'],
            'issues' => ['nullable', 'string'],
        ]);

        $report = DailySiteReport::create([
            ...$data,
            'project_id' => $project->id,
            'submitted_by' => $request->user()->id,
        ]);

        return ApiResponse::success($report, 'Daily site report saved.', 201);
    }

    public function dailyReportPdf(DailySiteReport $dailySiteReport): BinaryFileResponse
    {
        Gate::authorize('view', $dailySiteReport);

        $path = $this->siteOps->exportDailyReportPdf($dailySiteReport);

        return response()->download($path, "daily-report-{$dailySiteReport->id}.pdf")->deleteFileAfterSend(true);
    }

    public function storeInspection(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'template_id' => ['nullable', 'integer', 'exists:inspection_templates,id'],
            'inspection_date' => ['required', 'date'],
            'title' => ['required', 'string'],
            'results' => ['nullable', 'array'],
            'status' => ['required', 'in:pending,passed,failed'],
            'notes' => ['nullable', 'string'],
        ]);

        $inspection = Inspection::create([
            ...$data,
            'project_id' => $project->id,
            'inspector_id' => $request->user()->id,
        ]);

        return ApiResponse::success($inspection, 'Inspection recorded.', 201);
    }

    public function storeNcr(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'inspection_id' => ['nullable', 'integer', 'exists:inspections,id'],
            'ncr_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string'],
            'description' => ['required', 'string'],
            'severity' => ['required', 'in:minor,major,critical'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        return ApiResponse::success(NonConformanceReport::create([...$data, 'project_id' => $project->id]), 'NCR created.', 201);
    }

    public function storeSnag(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'title' => ['required', 'string'],
            'location' => ['nullable', 'string'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'deadline' => ['nullable', 'date'],
        ]);

        return ApiResponse::success(SnagItem::create([...$data, 'project_id' => $project->id]), 'Snag item created.', 201);
    }

    public function storeIncident(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'incident_date' => ['required', 'date'],
            'severity' => ['required', 'in:near_miss,minor,major,fatal'],
            'description' => ['required', 'string'],
            'corrective_action' => ['nullable', 'string'],
        ]);

        return ApiResponse::success(
            SafetyIncident::create([...$data, 'project_id' => $project->id, 'reported_by' => $request->user()->id]),
            'Safety incident reported.',
            201
        );
    }

    public function storePermit(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'permit_number' => ['required', 'string', 'max:64'],
            'work_type' => ['required', 'in:hot_work,confined_space,working_at_height,excavation,electrical'],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after:valid_from'],
            'issued_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        return ApiResponse::success(
            PermitToWork::create([...$data, 'project_id' => $project->id, 'approved_by' => $request->user()->id]),
            'Permit to work issued.',
            201
        );
    }

    public function storeRfi(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'rfi_number' => ['required', 'string', 'max:64'],
            'subject' => ['required', 'string'],
            'question' => ['required', 'string'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        return ApiResponse::success(
            Rfi::create([...$data, 'project_id' => $project->id, 'asked_by' => $request->user()->id]),
            'RFI created.',
            201
        );
    }

    public function answerRfi(Request $request, Rfi $rfi): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate(['response' => ['required', 'string']]);
        $rfi->update([
            'response' => $data['response'],
            'responded_by' => $request->user()->id,
            'responded_at' => now(),
            'status' => 'answered',
        ]);

        return ApiResponse::success($rfi->fresh(), 'RFI answered.');
    }

    public function storeSubmittal(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'submittal_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string'],
            'spec_section' => ['nullable', 'string'],
        ]);

        return ApiResponse::success(
            Submittal::create([...$data, 'project_id' => $project->id, 'submitted_by' => $request->user()->id]),
            'Submittal created.',
            201
        );
    }

    public function storeChangeOrder(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', ChangeOrder::class);

        $data = $request->validate([
            'co_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'cost_impact' => ['required', 'numeric'],
            'schedule_impact_days' => ['sometimes', 'integer'],
            'budget_line_id' => ['nullable', 'integer', 'exists:budget_lines,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
        ]);

        $co = ChangeOrder::create([
            ...$data,
            'project_id' => $project->id,
            'requested_by' => $request->user()->id,
        ]);

        return ApiResponse::success($co, 'Change order created.', 201);
    }

    public function submitChangeOrder(Request $request, ChangeOrder $changeOrder): JsonResponse
    {
        Gate::authorize('update', $changeOrder);

        $approvalRequest = $changeOrder->submitForApproval($request->user(), $request->input('notes'));

        return ApiResponse::success($approvalRequest, 'Change order submitted for approval.', 201);
    }

    public function changeOrderPdf(ChangeOrder $changeOrder): BinaryFileResponse
    {
        Gate::authorize('view', $changeOrder);

        $path = $this->siteOps->exportChangeOrderPdf($changeOrder);

        return response()->download($path, "co-{$changeOrder->co_number}.pdf")->deleteFileAfterSend(true);
    }

    public function storeMeeting(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $data = $request->validate([
            'meeting_date' => ['required', 'date'],
            'title' => ['required', 'string'],
            'attendees' => ['nullable', 'array'],
            'summary' => ['nullable', 'string'],
            'action_items' => ['nullable', 'array'],
            'action_items.*.description' => ['required', 'string'],
            'action_items.*.assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'action_items.*.due_date' => ['nullable', 'date'],
        ]);

        $meeting = MeetingMinute::create([
            'project_id' => $project->id,
            'meeting_date' => $data['meeting_date'],
            'title' => $data['title'],
            'attendees' => $data['attendees'] ?? [],
            'summary' => $data['summary'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        foreach ($data['action_items'] ?? [] as $item) {
            $meeting->actionItems()->create($item);
        }

        return ApiResponse::success($meeting->load('actionItems'), 'Meeting minutes saved.', 201);
    }

    public function convertActionToTask(Request $request, MeetingActionItem $actionItem): JsonResponse
    {
        Gate::authorize('create', DailySiteReport::class);

        $task = $this->siteOps->convertActionItemToTask($actionItem, $request->user());

        return ApiResponse::success($task, 'Action item converted to task.', 201);
    }
}
