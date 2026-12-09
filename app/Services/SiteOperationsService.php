<?php

namespace App\Services;

use App\Models\BudgetChangeRequest;
use App\Models\ChangeOrder;
use App\Models\DailySiteReport;
use App\Models\MeetingActionItem;
use App\Models\ProjectBudget;
use App\Models\User;
use App\Models\WbsItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SiteOperationsService
{
    public function __construct(
        private readonly BudgetService $budgetService,
        private readonly CriticalPathService $criticalPathService,
        private readonly BaselineService $baselineService,
        private readonly TaskAssignmentService $taskAssignmentService,
        private readonly AccountingReportService $reportService,
    ) {}

    /**
     * Apply an approved Change Order:
     * 1. Update Project contract_value
     * 2. Create a new ProjectBudget revision (preserving history)
     * 3. Reschedule impacted WBS task (or project end date) and capture a new ScheduleBaseline revision
     *
     * @return array{contract_value: float, budget_version: int|null, baseline_id: int|null}
     */
    public function applyApprovedChangeOrder(ChangeOrder $changeOrder): array
    {
        return DB::transaction(function () use ($changeOrder): array {
            $project = $changeOrder->project()->firstOrFail();
            $actor = $changeOrder->requester ?? User::query()->where('company_id', $project->company_id)->firstOrFail();

            // 1. Update Contract Value
            $newContractValue = round((float) $project->contract_value + (float) $changeOrder->cost_impact, 2);
            $projectUpdates = ['contract_value' => $newContractValue];

            if ($changeOrder->schedule_impact_days !== 0 && $project->planned_end_date) {
                $projectUpdates['planned_end_date'] = CarbonImmutable::instance($project->planned_end_date)
                    ->addDays($changeOrder->schedule_impact_days)
                    ->toDateString();
            }

            $project->update($projectUpdates);

            // 2. Update Budget (new revision via BudgetService)
            $budgetVersion = null;
            $currentBudget = ProjectBudget::query()
                ->where('project_id', $project->id)
                ->where('is_current', true)
                ->first();

            if ($currentBudget && (float) $changeOrder->cost_impact != 0.0) {
                $bcr = BudgetChangeRequest::create([
                    'company_id' => $project->company_id,
                    'project_id' => $project->id,
                    'project_budget_id' => $currentBudget->id,
                    'budget_line_id' => $changeOrder->budget_line_id,
                    'wbs_item_id' => $changeOrder->wbs_item_id,
                    'cost_code_id' => $changeOrder->cost_code_id,
                    'requested_by' => $actor->id,
                    'reference_number' => 'BCR-' . $changeOrder->co_number,
                    'title' => "CO {$changeOrder->co_number}: {$changeOrder->title}",
                    'reason' => $changeOrder->description,
                    'amount_delta' => $changeOrder->cost_impact,
                    'currency' => $project->currency ?? 'ETB',
                    'approval_status' => 'approved',
                    'approved_at' => now(),
                ]);

                $newBudget = $this->budgetService->applyApprovedChangeRequest($bcr);
                $budgetVersion = $newBudget->version;
            }

            // 3. Reschedule impacted WBS task and capture new ScheduleBaseline revision
            $baselineId = null;
            if ($changeOrder->schedule_impact_days !== 0) {
                if ($changeOrder->wbs_item_id) {
                    $task = WbsItem::query()->find($changeOrder->wbs_item_id);
                    if ($task && $task->planned_start_date) {
                        $newDuration = max(1, (int) $task->duration_days + $changeOrder->schedule_impact_days);
                        $this->criticalPathService->rescheduleTask($task, $task->planned_start_date, $newDuration);
                    }
                }

                $baseline = $this->baselineService->capture(
                    $project->fresh(),
                    $actor,
                    "Baseline after {$changeOrder->co_number}",
                    "Auto-captured from Change Order {$changeOrder->co_number} ({$changeOrder->schedule_impact_days}d impact)"
                );
                $baselineId = $baseline->id;
            }

            return [
                'contract_value' => $newContractValue,
                'budget_version' => $budgetVersion,
                'baseline_id' => $baselineId,
            ];
        });
    }

    public function convertActionItemToTask(MeetingActionItem $actionItem, User $actor): WbsItem
    {
        $actionItem->loadMissing('meeting');
        $meeting = $actionItem->meeting;

        return DB::transaction(function () use ($actionItem, $meeting, $actor): WbsItem {
            $task = WbsItem::create([
                'company_id' => $meeting->company_id,
                'project_id' => $meeting->project_id,
                'node_type' => WbsItem::TYPE_TASK,
                'title' => $actionItem->description,
                'due_date' => $actionItem->due_date?->toDateString(),
                'planned_start_date' => now()->toDateString(),
                'planned_end_date' => ($actionItem->due_date ?? now()->addDays(3))->toDateString(),
                'duration_days' => 3,
                'status' => 'not_started',
            ]);

            if ($actionItem->assigned_to) {
                $assignee = User::query()->find($actionItem->assigned_to);
                if ($assignee) {
                    $this->taskAssignmentService->assign($task, $assignee, 'R', $actor, 8, "From meeting: {$meeting->title}");
                }
            }

            $actionItem->update([
                'wbs_item_id' => $task->id,
                'status' => 'converted',
            ]);

            return $task;
        });
    }

    public function exportDailyReportPdf(DailySiteReport $report): string
    {
        $report->loadMissing(['project', 'submitter']);

        $lines = [
            "Project: {$report->project->code} - {$report->project->name}",
            "Date: {$report->report_date->toDateString()} | Weather: {$report->weather}",
            "Workforce Count: {$report->workforce_count}",
            "Submitted By: " . ($report->submitter?->name ?? 'N/A'),
            "Work Done: {$report->work_done}",
            "Issues: " . ($report->issues ?? 'None'),
        ];

        return $this->reportService->exportSimplePdf("Daily Site Report - {$report->report_date->toDateString()}", $lines);
    }

    public function exportChangeOrderPdf(ChangeOrder $co): string
    {
        $co->loadMissing(['project', 'requester']);

        $lines = [
            "Change Order: {$co->co_number} - {$co->title}",
            "Project: {$co->project->code} - {$co->project->name}",
            "Status: {$co->approval_status}",
            "Cost Impact: ETB {$co->cost_impact}",
            "Schedule Impact: {$co->schedule_impact_days} days",
            "Description: " . ($co->description ?? 'N/A'),
        ];

        return $this->reportService->exportSimplePdf("Change Order {$co->co_number}", $lines);
    }
}
