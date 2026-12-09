<?php

namespace App\Services;

use App\Models\CostCode;
use App\Models\Equipment;
use App\Models\EquipmentAllocation;
use App\Models\EquipmentBreakdown;
use App\Models\EquipmentMaintenanceSchedule;
use App\Models\EquipmentRental;
use App\Models\EquipmentUsageLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FleetService
{
    public function __construct(
        private readonly BudgetService $budgetService,
    ) {}

    public function allocateToProject(
        Equipment $equipment,
        Project $project,
        string $startDate,
        ?string $endDate = null,
        string $rateType = 'hourly',
        ?float $rateAmount = null,
        ?int $costCodeId = null,
        ?int $wbsItemId = null,
    ): EquipmentAllocation {
        return DB::transaction(function () use ($equipment, $project, $startDate, $endDate, $rateType, $rateAmount, $costCodeId, $wbsItemId): EquipmentAllocation {
            $rate = $rateAmount ?? ($rateType === 'daily' ? (float) $equipment->daily_rate : (float) $equipment->hourly_rate);

            $allocation = EquipmentAllocation::create([
                'company_id' => $equipment->company_id,
                'equipment_id' => $equipment->id,
                'project_id' => $project->id,
                'wbs_item_id' => $wbsItemId,
                'cost_code_id' => $costCodeId ?? $equipment->cost_code_id ?? $this->defaultEquipmentCostCodeId($equipment->company_id),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'rate_type' => $rateType,
                'rate_amount' => $rate,
                'status' => 'active',
            ]);

            $equipment->update(['status' => 'allocated']);

            return $allocation;
        });
    }

    public function logUsage(
        Equipment $equipment,
        Project $project,
        float $hoursUsed,
        string $logDate,
        User $actor,
        float $fuelLiters = 0,
        float $fuelCost = 0,
        ?int $costCodeId = null,
        ?int $wbsItemId = null,
        ?User $operator = null,
        ?string $notes = null,
    ): EquipmentUsageLog {
        if ($hoursUsed <= 0) {
            throw new InvalidArgumentException('Hours used must be greater than zero.');
        }

        return DB::transaction(function () use ($equipment, $project, $hoursUsed, $logDate, $actor, $fuelLiters, $fuelCost, $costCodeId, $wbsItemId, $operator, $notes): EquipmentUsageLog {
            $activeAllocation = EquipmentAllocation::query()
                ->where('equipment_id', $equipment->id)
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->latest('id')
                ->first();

            $resolvedCostCodeId = $costCodeId
                ?? $activeAllocation?->cost_code_id
                ?? $equipment->cost_code_id
                ?? $this->defaultEquipmentCostCodeId($equipment->company_id);

            $hourlyRate = (float) $equipment->hourly_rate;
            if ($activeAllocation) {
                $hourlyRate = $activeAllocation->rate_type === 'daily'
                    ? round((float) $activeAllocation->rate_amount / 8, 2)
                    : (float) $activeAllocation->rate_amount;
            }

            $equipmentCharge = round($hoursUsed * $hourlyRate, 2);
            $totalCost = round($equipmentCharge + $fuelCost, 2);

            $log = EquipmentUsageLog::create([
                'company_id' => $equipment->company_id,
                'equipment_id' => $equipment->id,
                'project_id' => $project->id,
                'wbs_item_id' => $wbsItemId ?? $activeAllocation?->wbs_item_id,
                'cost_code_id' => $resolvedCostCodeId,
                'operator_id' => $operator?->id ?? $actor->id,
                'log_date' => $logDate,
                'hours_used' => $hoursUsed,
                'fuel_liters' => $fuelLiters,
                'fuel_cost' => $fuelCost,
                'equipment_charge' => $equipmentCharge,
                'total_cost' => $totalCost,
                'notes' => $notes,
            ]);

            $equipment->increment('current_hours', $hoursUsed);

            // Check if any hour-based maintenance schedule is now overdue
            $equipment->refresh();
            $this->evaluateMaintenanceFlags($equipment);

            if ($totalCost > 0) {
                $this->budgetService->postActual($project, $actor, [
                    'wbs_item_id' => $log->wbs_item_id,
                    'cost_code_id' => $resolvedCostCodeId,
                    'source_type' => 'other',
                    'reference_number' => 'EQP-' . $log->id,
                    'description' => "Equipment usage: {$equipment->name} ({$hoursUsed} hrs)",
                    'amount' => $totalCost,
                    'incurred_date' => $logDate,
                ]);
            }

            return $log;
        });
    }

    public function reportBreakdown(
        Equipment $equipment,
        string $description,
        User $reporter,
        ?int $projectId = null,
        float $downtimeHours = 0,
        float $repairCost = 0,
    ): EquipmentBreakdown {
        return DB::transaction(function () use ($equipment, $description, $reporter, $projectId, $downtimeHours, $repairCost): EquipmentBreakdown {
            $breakdown = EquipmentBreakdown::create([
                'company_id' => $equipment->company_id,
                'equipment_id' => $equipment->id,
                'project_id' => $projectId,
                'reported_by' => $reporter->id,
                'reported_at' => now(),
                'downtime_hours' => $downtimeHours,
                'description' => $description,
                'repair_cost' => $repairCost,
                'status' => 'open',
            ]);

            $equipment->update(['status' => 'broken_down']);

            return $breakdown;
        });
    }

    public function resolveBreakdown(EquipmentBreakdown $breakdown, float $downtimeHours, float $repairCost = 0): EquipmentBreakdown
    {
        return DB::transaction(function () use ($breakdown, $downtimeHours, $repairCost): EquipmentBreakdown {
            $breakdown->update([
                'status' => 'resolved',
                'resolved_at' => now(),
                'downtime_hours' => $downtimeHours,
                'repair_cost' => $repairCost,
            ]);

            $breakdown->equipment->update(['status' => 'available']);

            return $breakdown->fresh();
        });
    }

    public function recordRentalCost(EquipmentRental $rental, float $amount, User $actor, ?string $notes = null): EquipmentRental
    {
        return DB::transaction(function () use ($rental, $amount, $actor, $notes): EquipmentRental {
            $rental->increment('total_billed', $amount);
            $costCodeId = $rental->cost_code_id ?? $this->defaultEquipmentCostCodeId($rental->company_id);

            $this->budgetService->postActual($rental->project, $actor, [
                'cost_code_id' => $costCodeId,
                'source_type' => 'other',
                'reference_number' => $rental->agreement_number,
                'description' => $notes ?? "Equipment rental ({$rental->vendor_name})",
                'amount' => $amount,
                'incurred_date' => now()->toDateString(),
            ]);

            return $rental->fresh();
        });
    }

    public function evaluateMaintenanceFlags(Equipment $equipment): int
    {
        $today = now()->startOfDay();
        $overdueCount = 0;

        foreach ($equipment->maintenanceSchedules()->where('is_active', true)->get() as $schedule) {
            $dateOverdue = $schedule->next_due_date !== null && $schedule->next_due_date->lt($today);
            $hoursOverdue = $schedule->next_due_hours !== null && (float) $equipment->current_hours >= (float) $schedule->next_due_hours;

            $isOverdue = $dateOverdue || $hoursOverdue;
            if ($schedule->is_overdue !== $isOverdue) {
                $schedule->update(['is_overdue' => $isOverdue]);
            }

            if ($isOverdue) {
                $overdueCount++;
            }
        }

        return $overdueCount;
    }

    /**
     * Utilization and cost-per-hour report across fleet (optionally filtered by project).
     *
     * @return list<array<string, mixed>>
     */
    public function utilizationReport(?int $projectId = null): array
    {
        $items = Equipment::query()->with(['usageLogs', 'breakdowns', 'maintenanceSchedules'])->get();

        return $items->map(function (Equipment $eq) use ($projectId): array {
            $logs = $projectId !== null
                ? $eq->usageLogs->where('project_id', $projectId)
                : $eq->usageLogs;

            $breakdowns = $projectId !== null
                ? $eq->breakdowns->where('project_id', $projectId)
                : $eq->breakdowns;

            $hoursUsed = (float) $logs->sum('hours_used');
            $totalCost = (float) $logs->sum('total_cost');
            $downtime = (float) $breakdowns->sum('downtime_hours');
            $totalAvailable = $hoursUsed + $downtime;

            return [
                'equipment_id' => $eq->id,
                'code' => $eq->code,
                'name' => $eq->name,
                'ownership_type' => $eq->ownership_type,
                'status' => $eq->status,
                'hours_used' => round($hoursUsed, 2),
                'downtime_hours' => round($downtime, 2),
                'total_cost' => round($totalCost, 2),
                'cost_per_hour' => $hoursUsed > 0 ? round($totalCost / $hoursUsed, 2) : 0.0,
                'utilization_percent' => $totalAvailable > 0 ? round(($hoursUsed / $totalAvailable) * 100, 2) : 0.0,
                'overdue_maintenance_count' => $eq->maintenanceSchedules->where('is_overdue', true)->count(),
            ];
        })->values()->all();
    }

    private function defaultEquipmentCostCodeId(int $companyId): ?int
    {
        return CostCode::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('category', 'equipment')
            ->value('id');
    }
}
