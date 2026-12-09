<?php

use App\Models\Project;
use App\Models\WbsItem;
use App\Services\BaselineService;
use App\Services\CriticalPathService;
use App\Services\ProgressRollupService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

it('rolls up progress weighted by task budget from tasks to work packages, phases, and project', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Rollup Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($pm): void {
        $project = Project::create([
            'code' => 'PRJ-ROLL',
            'name' => 'Bridge Construction',
            'project_manager_id' => $pm->id,
        ]);

        $phase = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_PHASE,
            'code' => '1',
            'title' => 'Superstructure',
            'budget_amount' => 100000,
        ]);

        $wp = WbsItem::create([
            'project_id' => $project->id,
            'parent_id' => $phase->id,
            'node_type' => WbsItem::TYPE_WORK_PACKAGE,
            'code' => '1.1',
            'title' => 'Deck Works',
            'budget_amount' => 100000,
        ]);

        // Task 1: 80% of budget, 50% complete
        WbsItem::create([
            'project_id' => $project->id,
            'parent_id' => $wp->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1.1',
            'title' => 'Steel Girders',
            'budget_amount' => 80000,
            'progress_percent' => 50,
            'duration_days' => 10,
        ]);

        // Task 2: 20% of budget, 100% complete
        WbsItem::create([
            'project_id' => $project->id,
            'parent_id' => $wp->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1.2',
            'title' => 'Formwork',
            'budget_amount' => 20000,
            'progress_percent' => 100,
            'duration_days' => 5,
        ]);

        $updated = app(ProgressRollupService::class)->recalculate($project);

        // Weighted average = (80000*50 + 20000*100) / 100000 = 60.00%
        expect((float) $wp->fresh()->progress_percent)->toBe(60.0)
            ->and((float) $phase->fresh()->progress_percent)->toBe(60.0)
            ->and((float) $updated->progress_percent)->toBe(60.0);
    });
});

it('falls back to effort_hours weighting when budgets are zero', function () {
    ['company' => $company] = createCompanyWithUser('Effort Co', 'Owner');

    app(TenantContext::class)->runAs($company->id, function (): void {
        $project = Project::create([
            'code' => 'PRJ-EFF',
            'name' => 'Design Phase',
        ]);

        WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'title' => 'Architectural Drawings',
            'effort_hours' => 300,
            'progress_percent' => 100,
        ]);

        WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'title' => 'MEP Drawings',
            'effort_hours' => 100,
            'progress_percent' => 0,
        ]);

        $updated = app(ProgressRollupService::class)->recalculate($project);

        // (300*100 + 100*0) / 400 = 75%
        expect((float) $updated->progress_percent)->toBe(75.0);
    });
});

it('captures a schedule baseline and computes variances after rescheduling', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Baseline Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($pm): void {
        $project = Project::create([
            'code' => 'PRJ-BASE',
            'name' => 'Warehouse',
            'project_manager_id' => $pm->id,
        ]);

        $task = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1',
            'title' => 'Roofing',
            'planned_start_date' => '2026-12-07',
            'planned_end_date' => '2026-12-10',
            'duration_days' => 4,
            'budget_amount' => 50000,
        ]);

        $baselineService = app(BaselineService::class);
        $baseline = $baselineService->capture($project, $pm, 'Initial Baseline');

        // Shift task 7 calendar days later
        app(CriticalPathService::class)->rescheduleTask($task, CarbonImmutable::parse('2026-12-14'));

        $comparison = $baselineService->compare($baseline);

        expect($comparison)->toHaveCount(1)
            ->and($comparison[0]['baseline_start'])->toBe('2026-12-07')
            ->and($comparison[0]['current_start'])->toBe('2026-12-14')
            ->and($comparison[0]['start_variance_days'])->toBe(7);
    });
});
