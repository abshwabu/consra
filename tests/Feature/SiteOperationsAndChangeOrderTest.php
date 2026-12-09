<?php

use App\Models\ApprovalWorkflow;
use App\Models\BoqItem;
use App\Models\ChangeOrder;
use App\Models\CostCode;
use App\Models\DailySiteReport;
use App\Models\MeetingMinute;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\Rfi;
use App\Models\ScheduleBaseline;
use App\Models\WbsItem;
use App\Services\ApprovalService;
use App\Services\BaselineService;
use App\Services\BudgetService;
use App\Services\SiteOperationsService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('updates contract value, budget revision, and schedule baseline when a change order is approved', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('CO Co', 'Owner');
    $pm = addUserToCompany($company, 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $owner, $pm): void {
        $workflow = ApprovalWorkflow::create([
            'company_id' => $company->id,
            'name' => 'Change Order Approval',
            'code' => 'CO_FLOW',
            'approvable_type' => ChangeOrder::class,
            'is_active' => true,
        ]);
        $workflow->steps()->create([
            'step_order' => 1,
            'name' => 'Owner Sign-Off',
            'role_name' => 'Owner',
            'is_required' => true,
        ]);

        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();
        $project = Project::create([
            'code' => 'PRJ-CO',
            'name' => 'Convention Center',
            'contract_value' => 1000000,
            'planned_start_date' => '2026-12-07',
            'planned_end_date' => '2026-12-11',
        ]);

        $task = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1',
            'title' => 'Roof Truss',
            'planned_start_date' => '2026-12-07',
            'planned_end_date' => '2026-12-11',
            'duration_days' => 5,
        ]);

        BoqItem::create([
            'project_id' => $project->id,
            'wbs_item_id' => $task->id,
            'cost_code_id' => $matCode->id,
            'item_code' => 'TR-1',
            'description' => 'Steel Truss',
            'unit' => 'ton',
            'quantity' => 10,
            'unit_rate' => 50000,
        ]);

        $budgetService = app(BudgetService::class);
        $v1 = $budgetService->createFromBoq($project, $pm, 'Initial Budget');
        $v1 = $budgetService->approveBudget($v1, $owner);
        $v1Line = $v1->lines->first();

        app(BaselineService::class)->capture($project, $pm, 'Initial Baseline');

        $co = ChangeOrder::create([
            'project_id' => $project->id,
            'project_budget_id' => $v1->id,
            'budget_line_id' => $v1Line->id,
            'wbs_item_id' => $task->id,
            'cost_code_id' => $matCode->id,
            'requested_by' => $pm->id,
            'co_number' => 'CO-001',
            'title' => 'Additional Cantilever Span',
            'cost_impact' => 150000,
            'schedule_impact_days' => 5,
        ]);

        $approvalReq = $co->submitForApproval($pm);
        app(ApprovalService::class)->approve($approvalReq, $owner, 'Approved variation');

        $project->refresh();
        $v2 = ProjectBudget::query()->where('project_id', $project->id)->where('version', 2)->firstOrFail();

        expect((float) $project->contract_value)->toBe(1150000.0)
            ->and((float) $v1->fresh()->total_budget)->toBe(500000.0)
            ->and($v1->fresh()->status)->toBe('superseded')
            ->and((float) $v2->total_budget)->toBe(650000.0)
            ->and($v2->is_current)->toBeTrue()
            ->and($task->fresh()->duration_days)->toBe(10)
            ->and(ScheduleBaseline::query()->where('project_id', $project->id)->count())->toBe(2);

        $pdf = app(SiteOperationsService::class)->exportChangeOrderPdf($co->fresh());
        expect(str_starts_with((string) file_get_contents($pdf), '%PDF-1.4'))->toBeTrue();
        @unlink($pdf);
    });
});

it('records daily site reports with PDF, RFIs, and converts meeting action items into assigned WBS tasks', function () {
    Storage::fake('public');

    ['company' => $company, 'user' => $pm] = createCompanyWithUser('SiteOps Co', 'Project Manager');
    $engineer = addUserToCompany($company, 'Site Engineer');

    app(TenantContext::class)->runAs($company->id, function () use ($pm, $engineer): void {
        $siteOps = app(SiteOperationsService::class);
        $project = Project::create(['code' => 'PRJ-SITE', 'name' => 'Hospital Wing']);

        $report = DailySiteReport::create([
            'project_id' => $project->id,
            'submitted_by' => $engineer->id,
            'report_date' => '2026-12-09',
            'weather' => 'sunny',
            'workforce_count' => 45,
            'work_done' => 'Completed column formwork on 2nd floor.',
        ]);
        $report->attachFile(UploadedFile::fake()->image('site.jpg'), 'site_photos');

        $pdf = $siteOps->exportDailyReportPdf($report);
        expect($report->attachments()->count())->toBe(1)
            ->and(str_starts_with((string) file_get_contents($pdf), '%PDF-1.4'))->toBeTrue();
        @unlink($pdf);

        $rfi = Rfi::create([
            'project_id' => $project->id,
            'rfi_number' => 'RFI-001',
            'subject' => 'Rebar lap length at column C4',
            'question' => 'Confirm lap splice length per structural drawing S-102.',
            'asked_by' => $engineer->id,
            'assigned_to' => $pm->id,
        ]);
        expect($rfi->fresh()->status)->toBe('open');

        $meeting = MeetingMinute::create([
            'project_id' => $project->id,
            'meeting_date' => '2026-12-09',
            'title' => 'Weekly Site Progress Meeting',
            'created_by' => $pm->id,
        ]);

        $actionItem = $meeting->actionItems()->create([
            'description' => 'Submit concrete cube test results',
            'assigned_to' => $engineer->id,
            'due_date' => '2026-12-12',
        ]);

        $task = $siteOps->convertActionItemToTask($actionItem, $pm);

        expect($task->title)->toBe('Submit concrete cube test results')
            ->and($task->assigned_to)->toBe($engineer->id)
            ->and($actionItem->fresh()->wbs_item_id)->toBe($task->id)
            ->and($actionItem->fresh()->status)->toBe('converted');
    });
});
