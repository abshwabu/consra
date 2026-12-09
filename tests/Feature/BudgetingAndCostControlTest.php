<?php

use App\Models\ApprovalWorkflow;
use App\Models\BoqItem;
use App\Models\BudgetAlert;
use App\Models\BudgetChangeRequest;
use App\Models\CostCode;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\WbsItem;
use App\Notifications\BudgetThresholdAlertNotification;
use App\Services\ApprovalService;
use App\Services\BoqExcelService;
use App\Services\BudgetService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

it('seeds default cost codes and supports BOQ Excel export and import', function () {
    ['company' => $company] = createCompanyWithUser('BOQ Co', 'Owner');

    app(TenantContext::class)->runAs($company->id, function (): void {
        $codes = CostCode::query()->pluck('code')->all();
        expect($codes)->toContain('01-LAB', '02-MAT', '03-EQP', '04-SUB', '05-OVH');

        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-BOQ', 'name' => 'Apartment Complex']);
        $wbs = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1',
            'title' => 'Concrete Works',
        ]);

        $boq = BoqItem::create([
            'project_id' => $project->id,
            'wbs_item_id' => $wbs->id,
            'cost_code_id' => $matCode->id,
            'item_code' => 'C-01',
            'description' => 'C-25 Ready Mix Concrete',
            'unit' => 'm3',
            'quantity' => 100,
            'unit_rate' => 5000,
            'markup_percent' => 10,
        ]);

        // 100 * 5000 = 500,000 + 10% = 550,000
        expect((float) $boq->base_amount)->toBe(500000.0)
            ->and((float) $boq->total_amount)->toBe(550000.0);

        $excel = app(BoqExcelService::class);
        $xlsxPath = $excel->exportToXlsx($project);
        expect(file_exists($xlsxPath))->toBeTrue();

        $boq->delete();
        $importedCount = $excel->importFromXlsx($project, $xlsxPath);
        @unlink($xlsxPath);

        expect($importedCount)->toBe(1)
            ->and(BoqItem::query()->where('project_id', $project->id)->count())->toBe(1);
    });
});

it('updates variance in real time when posting commitments and actuals and triggers 80%/100% alerts', function () {
    Notification::fake();

    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Variance Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($pm): void {
        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();

        $project = Project::create([
            'code' => 'PRJ-VAR',
            'name' => 'Office Tower',
            'project_manager_id' => $pm->id,
        ]);

        $wbs = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1',
            'title' => 'Steel Supply',
        ]);

        BoqItem::create([
            'project_id' => $project->id,
            'wbs_item_id' => $wbs->id,
            'cost_code_id' => $matCode->id,
            'item_code' => 'ST-01',
            'description' => 'Rebar 16mm',
            'unit' => 'kg',
            'quantity' => 1000,
            'unit_rate' => 100,
            'markup_percent' => 0,
        ]);

        $budgetService = app(BudgetService::class);
        $budget = $budgetService->createFromBoq($project, $pm, 'Initial Budget', contingencyAmount: 10000, reserveAmount: 5000);
        $budget = $budgetService->approveBudget($budget, $pm);

        expect((float) $budget->total_budget)->toBe(115000.0)
            ->and($budget->lines)->toHaveCount(3);

        // Post PO commitment of 85,000 (85% of 100,000 standard line -> triggers 80% warning!)
        $budgetService->postCommitment($project, [
            'wbs_item_id' => $wbs->id,
            'cost_code_id' => $matCode->id,
            'type' => 'po',
            'reference_number' => 'PO-001',
            'amount' => 85000,
        ]);

        $report = $budgetService->varianceReport($project);
        expect($report['summary']['total_committed'])->toBe(85000.0)
            ->and(BudgetAlert::query()->where('level', 'warning')->count())->toBe(1);

        Notification::assertSentTo($pm, BudgetThresholdAlertNotification::class);

        // Post actual cost of 105,000 (105% -> triggers 100% critical alert and negative variance!)
        $budgetService->postActual($project, $pm, [
            'wbs_item_id' => $wbs->id,
            'cost_code_id' => $matCode->id,
            'source_type' => 'invoice',
            'reference_number' => 'INV-001',
            'amount' => 105000,
        ]);

        $reportAfter = $budgetService->varianceReport($project);
        expect($reportAfter['summary']['total_actual'])->toBe(105000.0)
            ->and($reportAfter['lines'][0]['last_alert_level'])->toBe('critical')
            ->and($reportAfter['lines'][0]['variance'])->toBe(-5000.0)
            ->and(BudgetAlert::query()->where('level', 'critical')->count())->toBe(1);
    });
});

it('processes budget change requests through approval engine and preserves revision history', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('BCR Co', 'Owner');
    $pm = addUserToCompany($company, 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $pm, $owner): void {
        $workflow = ApprovalWorkflow::create([
            'company_id' => $company->id,
            'name' => 'Budget Change Approval',
            'code' => 'BCR_FLOW',
            'approvable_type' => BudgetChangeRequest::class,
            'is_active' => true,
        ]);

        $workflow->steps()->create([
            'step_order' => 1,
            'name' => 'Owner Approval',
            'role_name' => 'Owner',
            'is_required' => true,
            'allow_self_approval' => false,
        ]);

        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-BCR', 'name' => 'Hospital']);

        BoqItem::create([
            'project_id' => $project->id,
            'cost_code_id' => $matCode->id,
            'item_code' => 'M-1',
            'description' => 'Cement',
            'unit' => 'bag',
            'quantity' => 100,
            'unit_rate' => 1000,
        ]);

        $budgetService = app(BudgetService::class);
        $v1 = $budgetService->createFromBoq($project, $pm, 'Baseline Budget');
        $v1 = $budgetService->approveBudget($v1, $owner);
        $v1Line = $v1->lines->first();

        $bcr = BudgetChangeRequest::create([
            'project_id' => $project->id,
            'project_budget_id' => $v1->id,
            'budget_line_id' => $v1Line->id,
            'cost_code_id' => $matCode->id,
            'requested_by' => $pm->id,
            'reference_number' => 'BCR-001',
            'title' => 'Cement Price Escalation',
            'amount_delta' => 25000,
        ]);

        $approvalRequest = $bcr->submitForApproval($pm);
        app(ApprovalService::class)->approve($approvalRequest, $owner, 'Approved price adjustment');

        $v1->refresh();
        $v2 = ProjectBudget::query()->where('project_id', $project->id)->where('version', 2)->firstOrFail();

        expect($v1->status)->toBe('superseded')
            ->and($v1->is_current)->toBeFalse()
            ->and((float) $v1->total_budget)->toBe(100000.0)
            ->and($v2->status)->toBe('approved')
            ->and($v2->is_current)->toBeTrue()
            ->and((float) $v2->total_budget)->toBe(125000.0)
            ->and($bcr->fresh()->approval_status)->toBe('approved');
    });
});
