<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\BudgetAlert;
use App\Models\BudgetChangeRequest;
use App\Models\BudgetLine;
use App\Models\CostActual;
use App\Models\CostCommitment;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\User;
use App\Notifications\BudgetThresholdAlertNotification;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BudgetService
{
    public function createFromBoq(
        Project $project,
        User $creator,
        string $name,
        float $contingencyAmount = 0,
        float $reserveAmount = 0,
        ?string $notes = null,
    ): ProjectBudget {
        return DB::transaction(function () use ($project, $creator, $name, $contingencyAmount, $reserveAmount, $notes): ProjectBudget {
            $nextVersion = ((int) ProjectBudget::query()->where('project_id', $project->id)->max('version')) + 1;

            $budget = ProjectBudget::create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'version' => $nextVersion,
                'name' => $name,
                'status' => 'draft',
                'is_current' => false,
                'contingency_amount' => $contingencyAmount,
                'reserve_amount' => $reserveAmount,
                'created_by' => $creator->id,
                'notes' => $notes,
            ]);

            $boqGroups = BoqItem::query()
                ->where('project_id', $project->id)
                ->get()
                ->groupBy(fn (BoqItem $item) => ($item->wbs_item_id ?? 0) . ':' . ($item->cost_code_id ?? 0));

            $total = 0.0;

            foreach ($boqGroups as $items) {
                /** @var BoqItem $first */
                $first = $items->first();
                $amount = round((float) $items->sum('total_amount'), 2);
                $total += $amount;

                BudgetLine::create([
                    'company_id' => $project->company_id,
                    'project_budget_id' => $budget->id,
                    'project_id' => $project->id,
                    'wbs_item_id' => $first->wbs_item_id,
                    'cost_code_id' => $first->cost_code_id,
                    'line_type' => 'standard',
                    'description' => $first->description,
                    'budget_amount' => $amount,
                    'forecast_to_complete' => $amount,
                ]);
            }

            if ($contingencyAmount > 0) {
                BudgetLine::create([
                    'company_id' => $project->company_id,
                    'project_budget_id' => $budget->id,
                    'project_id' => $project->id,
                    'line_type' => 'contingency',
                    'description' => 'Project Contingency',
                    'budget_amount' => $contingencyAmount,
                    'forecast_to_complete' => $contingencyAmount,
                ]);
                $total += $contingencyAmount;
            }

            if ($reserveAmount > 0) {
                BudgetLine::create([
                    'company_id' => $project->company_id,
                    'project_budget_id' => $budget->id,
                    'project_id' => $project->id,
                    'line_type' => 'reserve',
                    'description' => 'Management Reserve',
                    'budget_amount' => $reserveAmount,
                    'forecast_to_complete' => $reserveAmount,
                ]);
                $total += $reserveAmount;
            }

            $budget->update(['total_budget' => round($total, 2)]);

            return $budget->load('lines');
        });
    }

    public function approveBudget(ProjectBudget $budget, User $approver): ProjectBudget
    {
        return DB::transaction(function () use ($budget, $approver): ProjectBudget {
            ProjectBudget::query()
                ->where('project_id', $budget->project_id)
                ->where('id', '!=', $budget->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'status' => 'superseded',
                ]);

            $budget->update([
                'status' => 'approved',
                'is_current' => true,
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            foreach ($budget->lines as $line) {
                $this->recalculateLineTotals($line);
            }

            return $budget->fresh(['lines']);
        });
    }

    public function postCommitment(Project $project, array $data): CostCommitment
    {
        return DB::transaction(function () use ($project, $data): CostCommitment {
            $line = $this->resolveBudgetLine($project, $data['budget_line_id'] ?? null, $data['wbs_item_id'] ?? null, $data['cost_code_id'] ?? null);

            $commitment = CostCommitment::create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'budget_line_id' => $line?->id,
                'wbs_item_id' => $data['wbs_item_id'] ?? $line?->wbs_item_id,
                'cost_code_id' => $data['cost_code_id'] ?? $line?->cost_code_id,
                'type' => $data['type'] ?? 'po',
                'reference_number' => $data['reference_number'],
                'vendor_name' => $data['vendor_name'] ?? null,
                'description' => $data['description'] ?? null,
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? $project->currency ?? 'ETB',
                'committed_date' => $data['committed_date'] ?? now()->toDateString(),
                'status' => $data['status'] ?? 'committed',
            ]);

            if ($line) {
                $this->recalculateLineTotals($line);
            }

            return $commitment;
        });
    }

    public function postActual(Project $project, User $poster, array $data): CostActual
    {
        return DB::transaction(function () use ($project, $poster, $data): CostActual {
            $line = $this->resolveBudgetLine($project, $data['budget_line_id'] ?? null, $data['wbs_item_id'] ?? null, $data['cost_code_id'] ?? null);

            $actual = CostActual::create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'budget_line_id' => $line?->id,
                'wbs_item_id' => $data['wbs_item_id'] ?? $line?->wbs_item_id,
                'cost_code_id' => $data['cost_code_id'] ?? $line?->cost_code_id,
                'commitment_id' => $data['commitment_id'] ?? null,
                'source_type' => $data['source_type'] ?? 'expense',
                'reference_number' => $data['reference_number'],
                'description' => $data['description'] ?? null,
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? $project->currency ?? 'ETB',
                'incurred_date' => $data['incurred_date'] ?? now()->toDateString(),
                'posted_by' => $poster->id,
            ]);

            if ($line) {
                $this->recalculateLineTotals($line);
            }

            return $actual;
        });
    }

    public function recalculateLineTotals(BudgetLine $line): BudgetLine
    {
        $committed = (float) CostCommitment::query()
            ->where('project_id', $line->project_id)
            ->where('status', 'committed')
            ->where(function ($q) use ($line): void {
                $q->where('budget_line_id', $line->id);
                if ($line->wbs_item_id || $line->cost_code_id) {
                    $q->orWhere(function ($sq) use ($line): void {
                        $sq->whereNull('budget_line_id')
                            ->when($line->wbs_item_id, fn ($wq) => $wq->where('wbs_item_id', $line->wbs_item_id))
                            ->when($line->cost_code_id, fn ($cq) => $cq->where('cost_code_id', $line->cost_code_id));
                    });
                }
            })
            ->sum('amount');

        $actual = (float) CostActual::query()
            ->where('project_id', $line->project_id)
            ->where(function ($q) use ($line): void {
                $q->where('budget_line_id', $line->id);
                if ($line->wbs_item_id || $line->cost_code_id) {
                    $q->orWhere(function ($sq) use ($line): void {
                        $sq->whereNull('budget_line_id')
                            ->when($line->wbs_item_id, fn ($wq) => $wq->where('wbs_item_id', $line->wbs_item_id))
                            ->when($line->cost_code_id, fn ($cq) => $cq->where('cost_code_id', $line->cost_code_id));
                    });
                }
            })
            ->sum('amount');

        $expectedTotal = max((float) $line->budget_amount, $committed);
        $forecastToComplete = round(max(0.0, $expectedTotal - $actual), 2);

        $line->update([
            'committed_amount' => round($committed, 2),
            'actual_amount' => round($actual, 2),
            'forecast_to_complete' => $forecastToComplete,
        ]);

        $line->refresh();
        $this->checkThresholds($line);

        return $line;
    }

    /**
     * Create a new approved budget revision from an approved BudgetChangeRequest without overwriting history.
     */
    public function applyApprovedChangeRequest(BudgetChangeRequest $changeRequest): ProjectBudget
    {
        return DB::transaction(function () use ($changeRequest): ProjectBudget {
            $oldBudget = $changeRequest->projectBudget()->with('lines')->firstOrFail();
            $nextVersion = ((int) ProjectBudget::query()->where('project_id', $changeRequest->project_id)->max('version')) + 1;

            ProjectBudget::query()
                ->where('project_id', $changeRequest->project_id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'status' => 'superseded',
                ]);

            $newBudget = ProjectBudget::create([
                'company_id' => $oldBudget->company_id,
                'project_id' => $oldBudget->project_id,
                'version' => $nextVersion,
                'name' => $oldBudget->name . " (Rev {$nextVersion})",
                'status' => 'approved',
                'is_current' => true,
                'contingency_amount' => $oldBudget->contingency_amount,
                'reserve_amount' => $oldBudget->reserve_amount,
                'created_by' => $changeRequest->requested_by,
                'approved_by' => $oldBudget->approved_by,
                'approved_at' => now(),
                'notes' => "Applied change request {$changeRequest->reference_number}: {$changeRequest->title}",
            ]);

            $applied = false;
            $newTotal = 0.0;

            foreach ($oldBudget->lines as $oldLine) {
                $amount = (float) $oldLine->budget_amount;
                if ($changeRequest->budget_line_id && (int) $oldLine->id === (int) $changeRequest->budget_line_id) {
                    $amount = round($amount + (float) $changeRequest->amount_delta, 2);
                    $applied = true;
                }

                $newLine = BudgetLine::create([
                    'company_id' => $oldLine->company_id,
                    'project_budget_id' => $newBudget->id,
                    'project_id' => $oldLine->project_id,
                    'wbs_item_id' => $oldLine->wbs_item_id,
                    'cost_code_id' => $oldLine->cost_code_id,
                    'line_type' => $oldLine->line_type,
                    'description' => $oldLine->description,
                    'budget_amount' => $amount,
                    'alert_threshold_warning' => $oldLine->alert_threshold_warning,
                    'alert_threshold_critical' => $oldLine->alert_threshold_critical,
                ]);

                // Re-point existing commitments/actuals to the new current revision line
                CostCommitment::query()->where('budget_line_id', $oldLine->id)->update(['budget_line_id' => $newLine->id]);
                CostActual::query()->where('budget_line_id', $oldLine->id)->update(['budget_line_id' => $newLine->id]);

                $this->recalculateLineTotals($newLine);
                $newTotal += $amount;
            }

            if (! $applied) {
                $delta = (float) $changeRequest->amount_delta;
                $newLine = BudgetLine::create([
                    'company_id' => $newBudget->company_id,
                    'project_budget_id' => $newBudget->id,
                    'project_id' => $newBudget->project_id,
                    'wbs_item_id' => $changeRequest->wbs_item_id,
                    'cost_code_id' => $changeRequest->cost_code_id,
                    'line_type' => 'standard',
                    'description' => $changeRequest->title,
                    'budget_amount' => $delta,
                    'forecast_to_complete' => max(0.0, $delta),
                ]);
                $this->recalculateLineTotals($newLine);
                $newTotal += $delta;
            }

            $newBudget->update(['total_budget' => round($newTotal, 2)]);

            return $newBudget->fresh('lines');
        });
    }

    /**
     * Variance report per project, cost code, and WBS item.
     *
     * @return array<string, mixed>
     */
    public function varianceReport(Project $project): array
    {
        $budget = ProjectBudget::query()
            ->where('project_id', $project->id)
            ->where('is_current', true)
            ->with(['lines.costCode', 'lines.wbsItem'])
            ->first();

        if (! $budget) {
            return [
                'budget' => null,
                'summary' => [
                    'total_budget' => 0.0,
                    'total_committed' => 0.0,
                    'total_actual' => 0.0,
                    'total_forecast_to_complete' => 0.0,
                    'total_variance' => 0.0,
                    'utilization_percent' => 0.0,
                ],
                'by_cost_code' => [],
                'by_wbs_item' => [],
                'lines' => [],
            ];
        }

        $lines = $budget->lines;
        $totalBudget = (float) $lines->sum('budget_amount');
        $totalCommitted = (float) $lines->sum('committed_amount');
        $totalActual = (float) $lines->sum('actual_amount');
        $totalForecast = (float) $lines->sum('forecast_to_complete');
        $totalVariance = round($totalBudget - ($totalActual + $totalForecast), 2);

        $groupAggregate = function ($grouped, string $labelKey) {
            return $grouped->map(function ($group, $key) use ($labelKey) {
                $b = (float) $group->sum('budget_amount');
                $c = (float) $group->sum('committed_amount');
                $a = (float) $group->sum('actual_amount');
                $f = (float) $group->sum('forecast_to_complete');

                return [
                    'id' => $key ?: null,
                    'label' => $labelKey === 'cost_code'
                        ? ($group->first()->costCode?->name ?? 'Unassigned')
                        : ($group->first()->wbsItem?->title ?? 'Project-Level'),
                    'budget' => round($b, 2),
                    'committed' => round($c, 2),
                    'actual' => round($a, 2),
                    'forecast_to_complete' => round($f, 2),
                    'variance' => round($b - ($a + $f), 2),
                ];
            })->values();
        };

        return [
            'budget' => [
                'id' => $budget->id,
                'version' => $budget->version,
                'name' => $budget->name,
                'status' => $budget->status,
            ],
            'summary' => [
                'total_budget' => round($totalBudget, 2),
                'total_committed' => round($totalCommitted, 2),
                'total_actual' => round($totalActual, 2),
                'total_forecast_to_complete' => round($totalForecast, 2),
                'total_variance' => $totalVariance,
                'utilization_percent' => $totalBudget > 0 ? round(($totalActual / $totalBudget) * 100, 2) : 0.0,
            ],
            'by_cost_code' => $groupAggregate($lines->groupBy('cost_code_id'), 'cost_code'),
            'by_wbs_item' => $groupAggregate($lines->groupBy('wbs_item_id'), 'wbs_item'),
            'lines' => $lines->map(fn (BudgetLine $l) => [
                'id' => $l->id,
                'line_type' => $l->line_type,
                'description' => $l->description,
                'cost_code' => $l->costCode?->code,
                'wbs_item' => $l->wbsItem?->title,
                'budget_amount' => (float) $l->budget_amount,
                'committed_amount' => (float) $l->committed_amount,
                'actual_amount' => (float) $l->actual_amount,
                'forecast_to_complete' => (float) $l->forecast_to_complete,
                'variance' => round((float) $l->budget_amount - ((float) $l->actual_amount + (float) $l->forecast_to_complete), 2),
                'utilization_percent' => $l->utilizationPercent(),
                'last_alert_level' => $l->last_alert_level,
            ])->values(),
        ];
    }

    private function resolveBudgetLine(Project $project, ?int $budgetLineId, ?int $wbsItemId, ?int $costCodeId): ?BudgetLine
    {
        if ($budgetLineId !== null) {
            return BudgetLine::query()->where('project_id', $project->id)->findOrFail($budgetLineId);
        }

        $currentBudget = ProjectBudget::query()
            ->where('project_id', $project->id)
            ->where('is_current', true)
            ->first();

        if (! $currentBudget) {
            return null;
        }

        return BudgetLine::query()
            ->where('project_budget_id', $currentBudget->id)
            ->when($wbsItemId !== null, fn ($q) => $q->where('wbs_item_id', $wbsItemId))
            ->when($costCodeId !== null, fn ($q) => $q->where('cost_code_id', $costCodeId))
            ->first();
    }

    private function checkThresholds(BudgetLine $line): void
    {
        $utilization = $line->utilizationPercent();
        $level = null;
        $threshold = null;

        if ($utilization >= (float) $line->alert_threshold_critical) {
            $level = 'critical';
            $threshold = (float) $line->alert_threshold_critical;
        } elseif ($utilization >= (float) $line->alert_threshold_warning) {
            $level = 'warning';
            $threshold = (float) $line->alert_threshold_warning;
        }

        if ($level === null || $line->last_alert_level === $level) {
            return;
        }

        // Do not downgrade critical back to warning
        if ($line->last_alert_level === 'critical' && $level === 'warning') {
            return;
        }

        $alert = BudgetAlert::create([
            'company_id' => $line->company_id,
            'project_id' => $line->project_id,
            'budget_line_id' => $line->id,
            'level' => $level,
            'threshold_percent' => $threshold,
            'utilization_percent' => $utilization,
            'message' => "Budget line \"{$line->description}\" reached {$utilization}% (threshold: {$threshold}%).",
            'triggered_at' => now(),
        ]);

        $line->update(['last_alert_level' => $level]);

        $pm = $line->project?->projectManager;
        if ($pm) {
            $pm->notify(new BudgetThresholdAlertNotification($alert));
        }
    }
}
