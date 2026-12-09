<?php

use App\Jobs\DetectOverdueMaintenanceJob;
use App\Models\BoqItem;
use App\Models\CostActual;
use App\Models\CostCode;
use App\Models\Equipment;
use App\Models\EquipmentRental;
use App\Models\Project;
use App\Notifications\EquipmentMaintenanceDueNotification;
use App\Services\BudgetService;
use App\Services\FleetService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

it('calculates equipment depreciation and posts usage charges to project cost code', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Fleet Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($pm): void {
        $fleet = app(FleetService::class);
        $budgetService = app(BudgetService::class);
        $eqpCode = CostCode::query()->where('code', '03-EQP')->firstOrFail();

        $project = Project::create(['code' => 'PRJ-FLT', 'name' => 'Ring Road']);
        BoqItem::create([
            'project_id' => $project->id,
            'cost_code_id' => $eqpCode->id,
            'item_code' => 'EQ-1',
            'description' => 'Excavation Plant',
            'unit' => 'hr',
            'quantity' => 100,
            'unit_rate' => 2500,
        ]);
        $budget = $budgetService->createFromBoq($project, $pm, 'Base');
        $budgetService->approveBudget($budget, $pm);

        $excavator = Equipment::create([
            'cost_code_id' => $eqpCode->id,
            'code' => 'EXC-01',
            'name' => 'CAT 320D Excavator',
            'ownership_type' => 'owned',
            'purchase_cost' => 5000000,
            'salvage_value' => 500000,
            'useful_life_years' => 5,
            'depreciation_method' => 'straight_line',
            'hourly_rate' => 2000,
            'current_hours' => 240,
        ]);

        // Straight-line annual depreciation = (5,000,000 - 500,000) / 5 = 900,000
        expect($excavator->annualDepreciation())->toBe(900000.0)
            ->and($excavator->bookValue())->toBe(5000000.0);

        $fleet->allocateToProject($excavator, $project, now()->toDateString(), null, 'hourly', 2200, $eqpCode->id);

        // Log 10 hours @ 2200 = 22,000 + 3,000 fuel = 25,000 total
        $log = $fleet->logUsage($excavator, $project, 10, now()->toDateString(), $pm, 30, 3000);

        expect((float) $log->equipment_charge)->toBe(22000.0)
            ->and((float) $log->total_cost)->toBe(25000.0)
            ->and((float) $excavator->fresh()->current_hours)->toBe(250.0);

        $actual = CostActual::query()
            ->where('project_id', $project->id)
            ->where('cost_code_id', $eqpCode->id)
            ->first();

        expect($actual)->not->toBeNull()
            ->and((float) $actual->amount)->toBe(25000.0);

        // Breakdown & downtime tracking
        $bd = $fleet->reportBreakdown($excavator, 'Hydraulic hose burst', $pm, $project->id);
        $fleet->resolveBreakdown($bd, 2.5, 4500);

        $report = $fleet->utilizationReport($project->id);
        expect($report[0]['hours_used'])->toBe(10.0)
            ->and($report[0]['downtime_hours'])->toBe(2.5)
            ->and($report[0]['cost_per_hour'])->toBe(2500.0)
            ->and($report[0]['utilization_percent'])->toBe(80.0);
    });
});

it('flags overdue maintenance schedules and notifies managers', function () {
    Notification::fake();

    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Maint Co', 'Project Manager');

    $schedule = app(TenantContext::class)->runAs($company->id, function () use ($company, $pm) {
        $eqpCode = CostCode::query()->where('code', '03-EQP')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-MNT', 'name' => 'Dam']);

        $loader = Equipment::create([
            'cost_code_id' => $eqpCode->id,
            'code' => 'LDR-01',
            'name' => 'Wheel Loader',
            'ownership_type' => 'owned',
            'hourly_rate' => 1500,
            'current_hours' => 495,
        ]);

        $schedule = $loader->maintenanceSchedules()->create([
            'company_id' => $company->id,
            'title' => '500h Engine Service',
            'schedule_type' => 'hours',
            'interval_hours' => 500,
            'next_due_hours' => 500,
            'is_active' => true,
        ]);

        // Logging 8 hours pushes current_hours to 503 >= 500 -> flags overdue immediately!
        app(FleetService::class)->logUsage($loader, $project, 8, now()->toDateString(), $pm);

        return $schedule->fresh();
    });

    expect($schedule->is_overdue)->toBeTrue();

    app()->call([new DetectOverdueMaintenanceJob(), 'handle']);

    Notification::assertSentTo($pm, EquipmentMaintenanceDueNotification::class);
});

it('tracks rental agreements and posts rental costs to project', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Rent Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($pm): void {
        $eqpCode = CostCode::query()->where('code', '03-EQP')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-RNT', 'name' => 'Tower']);

        $crane = Equipment::create([
            'cost_code_id' => $eqpCode->id,
            'code' => 'CRN-01',
            'name' => 'Tower Crane 8T',
            'ownership_type' => 'rented',
        ]);

        $rental = EquipmentRental::create([
            'equipment_id' => $crane->id,
            'project_id' => $project->id,
            'cost_code_id' => $eqpCode->id,
            'vendor_name' => 'Abyssinia Cranes PLC',
            'agreement_number' => 'RNT-001',
            'start_date' => now()->toDateString(),
            'rate_type' => 'monthly',
            'rate_amount' => 180000,
        ]);

        $updated = app(FleetService::class)->recordRentalCost($rental, 180000, $pm);

        expect((float) $updated->total_billed)->toBe(180000.0)
            ->and((float) CostActual::query()->where('reference_number', 'RNT-001')->value('amount'))->toBe(180000.0);
    });
});
