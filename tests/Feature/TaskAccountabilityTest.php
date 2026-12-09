<?php

use App\Contracts\Notifications\SmsChannelInterface;
use App\Contracts\Notifications\TelegramChannelInterface;
use App\Jobs\DetectOverdueTasksJob;
use App\Models\Crew;
use App\Models\Project;
use App\Models\Subcontractor;
use App\Models\WbsItem;
use App\Notifications\TaskAtRiskNotification;
use App\Notifications\TaskOverdueNotification;
use App\Services\TaskAssignmentService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('tracks RACI assignments across users, subcontractors, crews, approver, and full ownership history', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('RACI Co', 'Project Manager');
    $engineer = addUserToCompany($company, 'Site Engineer');
    $foreman = addUserToCompany($company, 'Foreman');
    $owner = addUserToCompany($company, 'Owner');

    $task = app(TenantContext::class)->runAs($company->id, function () use ($pm): WbsItem {
        $project = Project::create(['code' => 'PRJ-RACI', 'name' => 'Mall Project', 'project_manager_id' => $pm->id]);

        return WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1',
            'title' => 'MEP Rough-In',
            'priority' => 'high',
            'due_date' => now()->addDays(5)->toDateString(),
            'budget_amount' => 50000,
        ]);
    });

    $sub = app(TenantContext::class)->runAs($company->id, fn () => Subcontractor::create([
        'code' => 'SUB-1',
        'name' => 'Addis Electro-Mech PLC',
        'trade' => 'MEP',
    ]));

    $crew = app(TenantContext::class)->runAs($company->id, fn () => Crew::create([
        'code' => 'CRW-1',
        'name' => 'Electrical Crew A',
        'lead_user_id' => $foreman->id,
        'member_count' => 6,
    ]));

    Sanctum::actingAs($pm);

    // Assign Engineer as R, PM as A, Subcontractor as C, Crew as I
    $this->postJson("/api/v1/wbs/{$task->id}/assign", [
        'assignee_kind' => 'user',
        'assignee_id' => $engineer->id,
        'raci_role' => 'R',
        'allocated_hours' => 40,
    ])->assertCreated();

    $this->postJson("/api/v1/wbs/{$task->id}/assign", [
        'assignee_kind' => 'user',
        'assignee_id' => $pm->id,
        'raci_role' => 'A',
    ])->assertCreated();

    $this->postJson("/api/v1/wbs/{$task->id}/assign", [
        'assignee_kind' => 'subcontractor',
        'assignee_id' => $sub->id,
        'raci_role' => 'C',
    ])->assertCreated();

    $this->postJson("/api/v1/wbs/{$task->id}/assign", [
        'assignee_kind' => 'crew',
        'assignee_id' => $crew->id,
        'raci_role' => 'I',
    ])->assertCreated();

    // Reassign R from Engineer to Foreman
    $this->postJson("/api/v1/wbs/{$task->id}/reassign", [
        'raci_role' => 'R',
        'from_assignee_kind' => 'user',
        'from_assignee_id' => $engineer->id,
        'to_assignee_kind' => 'user',
        'to_assignee_id' => $foreman->id,
        'reason' => 'Engineer moved to Site B',
    ])->assertOk();

    // Approve task as Owner
    Sanctum::actingAs($owner);
    $this->postJson("/api/v1/wbs/{$task->id}/approve")->assertOk();

    // Anyone in the company can inspect full accountability
    $summary = $this->getJson("/api/v1/wbs/{$task->id}/accountability")
        ->assertOk()
        ->json('data');

    expect($summary['raci']['R'])->toHaveCount(1)
        ->and($summary['raci']['R'][0]['name'])->toBe($foreman->name)
        ->and($summary['raci']['A'][0]['name'])->toBe($pm->name)
        ->and($summary['raci']['C'][0]['name'])->toBe('Addis Electro-Mech PLC')
        ->and($summary['raci']['I'][0]['name'])->toBe('Electrical Crew A')
        ->and($summary['approved_by']['id'])->toBe($owner->id)
        ->and($summary['ownership_history'])->toHaveCount(5);
});

it('handles blockers, time logging with photo evidence, and workload summary', function () {
    Storage::fake('public');

    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Work Co', 'Project Manager');
    $engineer = addUserToCompany($company, 'Site Engineer');

    $project = app(TenantContext::class)->runAs($company->id, fn () => Project::create([
        'code' => 'PRJ-WK',
        'name' => 'Clinic Building',
        'project_manager_id' => $pm->id,
    ]));

    $overdueTask = app(TenantContext::class)->runAs($company->id, fn () => WbsItem::create([
        'project_id' => $project->id,
        'node_type' => WbsItem::TYPE_TASK,
        'title' => 'Slab Pouring',
        'due_date' => now()->subDay()->toDateString(),
        'status' => 'in_progress',
        'budget_amount' => 100000,
    ]));

    app(TenantContext::class)->runAs($company->id, function () use ($overdueTask, $engineer, $pm): void {
        app(TaskAssignmentService::class)->assign($overdueTask, $engineer, 'R', $pm, 24);
    });

    Sanctum::actingAs($engineer);

    // Report blocker -> task becomes blocked
    $blockerId = $this->postJson("/api/v1/wbs/{$overdueTask->id}/blockers", [
        'reason' => 'Waiting for concrete pump',
        'owner_id' => $pm->id,
    ])->assertCreated()->json('data.id');

    expect($overdueTask->fresh()->status)->toBe('blocked');

    // Resolve blocker -> task returns to in_progress
    $this->postJson("/api/v1/task-blockers/{$blockerId}/resolve", [
        'resolution_notes' => 'Pump arrived on site',
    ])->assertOk();

    expect($overdueTask->fresh()->status)->toBe('in_progress');

    // Log time + progress + photo evidence
    $this->post("/api/v1/wbs/{$overdueTask->id}/time-logs", [
        'work_date' => now()->toDateString(),
        'hours_logged' => 6.5,
        'progress_percent_after' => 50,
        'notes' => 'Half slab poured',
        'photo' => UploadedFile::fake()->image('slab.jpg'),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.hours_logged', 6.5);

    expect((float) $overdueTask->fresh()->progress_percent)->toBe(50.0)
        ->and((float) $project->fresh()->progress_percent)->toBe(50.0);

    // My Tasks & Workload API
    $this->getJson('/api/v1/my-tasks?overdue_only=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $workload = $this->getJson('/api/v1/workload')
        ->assertOk()
        ->json('data');

    $engRow = collect($workload)->firstWhere('user_id', $engineer->id);
    expect($engRow['assigned_tasks_count'])->toBe(1)
        ->and($engRow['overdue_tasks_count'])->toBe(1)
        ->and($engRow['hours_planned'])->toBe(24)
        ->and($engRow['hours_logged'])->toBe(6.5);
});

it('detects overdue and at-risk tasks and dispatches notifications across channels', function () {
    Notification::fake();

    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Notify Co', 'Project Manager');
    $engineer = addUserToCompany($company, 'Site Engineer');
    $engineer->update(['phone' => '+251911000111', 'telegram_chat_id' => '998877']);

    app(TenantContext::class)->runAs($company->id, function () use ($pm, $engineer): void {
        $project = Project::create(['code' => 'PRJ-NOTIF', 'name' => 'School']);

        $overdue = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'title' => 'Overdue Excavation',
            'due_date' => now()->subDays(2)->toDateString(),
            'status' => 'in_progress',
            'progress_percent' => 30,
        ]);

        $atRisk = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'title' => 'At-Risk Plastering',
            'due_date' => now()->addDay()->toDateString(),
            'status' => 'in_progress',
            'progress_percent' => 20,
        ]);

        $svc = app(TaskAssignmentService::class);
        $svc->assign($overdue, $engineer, 'R', $pm);
        $svc->assign($atRisk, $engineer, 'R', $pm);
    });

    app()->call([new DetectOverdueTasksJob(), 'handle']);

    Notification::assertSentTo($engineer, TaskOverdueNotification::class);
    Notification::assertSentTo($engineer, TaskAtRiskNotification::class);

    // Verify SMS & Telegram interfaces are bound and callable
    expect(app(SmsChannelInterface::class))->toBeInstanceOf(SmsChannelInterface::class)
        ->and(app(TelegramChannelInterface::class))->toBeInstanceOf(TelegramChannelInterface::class);
});
