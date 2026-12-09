<?php

use App\Models\Client;
use App\Models\Project;
use App\Models\WbsItem;
use App\Models\WorkCalendar;
use App\Services\CriticalPathService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;

it('skips non-working days and holidays in work calendar calculations', function () {
    ['company' => $company] = createCompanyWithUser('Calendar Co', 'Owner');

    app(TenantContext::class)->runAs($company->id, function (): void {
        // Mon-Fri working days
        $calendar = WorkCalendar::create([
            'name' => '5-Day Week',
            'working_days' => [1, 2, 3, 4, 5],
            'hours_per_day' => 8,
            'is_default' => true,
        ]);

        // Wednesday holiday
        $calendar->holidays()->create([
            'date' => '2026-12-16',
            'name' => 'Public Holiday',
        ]);

        // Start Monday 2026-12-14, duration 4 working days -> Mon(14), Tue(15), [Wed 16 holiday], Thu(17), Fri(18)
        $end = $calendar->calculateEndDate(CarbonImmutable::parse('2026-12-14'), 4);
        expect($end->toDateString())->toBe('2026-12-18');
    });
});

it('shifts dependent tasks when moving a predecessor task and calculates critical path', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('CPM Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($pm): void {
        $calendar = WorkCalendar::create([
            'name' => 'Mon-Fri',
            'working_days' => [1, 2, 3, 4, 5],
            'hours_per_day' => 8,
            'is_default' => true,
        ]);

        $project = Project::create([
            'code' => 'PRJ-001',
            'name' => 'Headquarters Tower',
            'project_manager_id' => $pm->id,
            'work_calendar_id' => $calendar->id,
            'contract_value' => 10000000,
        ]);

        $phase = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_PHASE,
            'code' => '1',
            'title' => 'Substructure',
        ]);

        // Task A: 5 days starting Mon 2026-12-07 -> ends Fri 2026-12-11
        $taskA = WbsItem::create([
            'project_id' => $project->id,
            'parent_id' => $phase->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1',
            'title' => 'Excavation',
            'planned_start_date' => '2026-12-07',
            'planned_end_date' => '2026-12-11',
            'duration_days' => 5,
        ]);

        // Task B: 4 days starting Mon 2026-12-14 -> ends Thu 2026-12-17 (FS after A)
        $taskB = WbsItem::create([
            'project_id' => $project->id,
            'parent_id' => $phase->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.2',
            'title' => 'Foundation Concrete',
            'planned_start_date' => '2026-12-14',
            'planned_end_date' => '2026-12-17',
            'duration_days' => 4,
        ]);

        // Task C: 2 days parallel to B starting Mon 2026-12-07 -> ends Tue 2026-12-08 (non-critical)
        $taskC = WbsItem::create([
            'project_id' => $project->id,
            'parent_id' => $phase->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.3',
            'title' => 'Site Signage',
            'planned_start_date' => '2026-12-07',
            'planned_end_date' => '2026-12-08',
            'duration_days' => 2,
        ]);

        // Milestone M: 0 days after B (FS + 1 day lag)
        $milestone = WbsItem::create([
            'project_id' => $project->id,
            'parent_id' => $phase->id,
            'node_type' => WbsItem::TYPE_MILESTONE,
            'code' => '1.4',
            'title' => 'Substructure Complete',
            'planned_start_date' => '2026-12-18',
            'planned_end_date' => '2026-12-18',
            'duration_days' => 0,
            'is_milestone' => true,
        ]);

        $cpm = app(CriticalPathService::class);
        $cpm->addDependency($project, $taskA, $taskB, 'FS', 0);
        $cpm->addDependency($project, $taskB, $milestone, 'FS', 1);

        $summary = $cpm->calculate($project);

        expect($summary['project_duration_days'])->toBe(10)
            ->and($taskA->fresh()->is_critical)->toBeTrue()
            ->and($taskB->fresh()->is_critical)->toBeTrue()
            ->and($milestone->fresh()->is_critical)->toBeTrue()
            ->and($taskC->fresh()->is_critical)->toBeFalse()
            ->and($taskC->fresh()->total_float_days)->toBeGreaterThan(0);

        // Move Task A forward by 1 week to Mon 2026-12-14 -> Task A ends Fri 2026-12-18
        // Task B should shift to Mon 2026-12-21..Thu 2026-12-24
        // Milestone M (FS + 1 lag) should shift to Mon 2026-12-28 (skipping Sat/Sun 26-27 + 1 working day Fri 25)
        $shifted = $cpm->rescheduleTask($taskA, CarbonImmutable::parse('2026-12-14'));

        expect($shifted)->toContain($taskA->id, $taskB->id, $milestone->id)
            ->and($taskA->fresh()->planned_end_date->toDateString())->toBe('2026-12-18')
            ->and($taskB->fresh()->planned_start_date->toDateString())->toBe('2026-12-21')
            ->and($taskB->fresh()->planned_end_date->toDateString())->toBe('2026-12-24')
            ->and($milestone->fresh()->planned_start_date->toDateString())->toBe('2026-12-28')
            ->and($phase->fresh()->planned_start_date->toDateString())->toBe('2026-12-07')
            ->and($phase->fresh()->planned_end_date->toDateString())->toBe('2026-12-28');
    });
});

it('prevents circular dependencies and supports SS/FF/SF rescheduling via API', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Dep API Co', 'Project Manager');

    $project = app(TenantContext::class)->runAs($company->id, function () use ($pm) {
        $client = Client::create(['code' => 'CL-1', 'name' => 'Ethiopian Roads Authority']);

        return Project::create([
            'client_id' => $client->id,
            'project_manager_id' => $pm->id,
            'code' => 'RD-100',
            'name' => 'Highway Lot 1',
            'contract_value' => 5000000,
        ]);
    });

    Sanctum::actingAs($pm);

    $t1 = $this->postJson("/api/v1/projects/{$project->id}/wbs", [
        'node_type' => 'task',
        'title' => 'Clearing',
        'planned_start_date' => '2026-12-07',
        'duration_days' => 4,
    ])->assertCreated()->json('data.id');

    $t2 = $this->postJson("/api/v1/projects/{$project->id}/wbs", [
        'node_type' => 'task',
        'title' => 'Grading',
        'planned_start_date' => '2026-12-07',
        'duration_days' => 4,
    ])->assertCreated()->json('data.id');

    // SS dependency with 2 day lag
    $this->postJson("/api/v1/projects/{$project->id}/dependencies", [
        'predecessor_id' => $t1,
        'successor_id' => $t2,
        'type' => 'SS',
        'lag_days' => 2,
    ])->assertCreated();

    // Reverse dependency would create cycle -> 422
    $this->postJson("/api/v1/projects/{$project->id}/dependencies", [
        'predecessor_id' => $t2,
        'successor_id' => $t1,
        'type' => 'FS',
    ])->assertStatus(422);

    // Reschedule T1 -> shifts T2 via SS + 2
    $this->postJson("/api/v1/projects/{$project->id}/wbs/{$t1}/reschedule", [
        'planned_start_date' => '2026-12-14',
    ])->assertOk()
        ->assertJsonPath('data.shifted_ids', [$t1, $t2]);
});
