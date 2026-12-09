<?php

use App\Models\Attachment;
use App\Models\DailySiteReport;
use App\Models\DevicePushToken;
use App\Models\Employee;
use App\Models\Project;
use App\Models\SafetyIncident;
use App\Models\SnagItem;
use App\Models\WbsItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('supports delta pull, idempotent offline queue push, and conflict detection', function () {
    ['company' => $company, 'user' => $engineer] = createCompanyWithUser('Mobile Co', 'Site Engineer');

    $projectId = null;
    $taskId = null;
    $employeeId = null;

    app(TenantContext::class)->runAs($company->id, function () use ($company, $engineer, &$projectId, &$taskId, &$employeeId): void {
        $project = Project::create([
            'company_id' => $company->id,
            'code' => 'PRJ-MOB-1',
            'name' => 'Mobile Site Project',
            'project_manager_id' => $engineer->id,
        ]);
        $projectId = $project->id;

        $task = WbsItem::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'code' => '1.1',
            'title' => 'Column Pouring',
            'node_type' => WbsItem::TYPE_TASK,
            'progress_percent' => 10,
            'status' => 'in_progress',
        ]);
        $taskId = $task->id;

        $emp = Employee::create([
            'company_id' => $company->id,
            'user_id' => $engineer->id,
            'employee_number' => 'EMP-MOB-1',
            'full_name' => 'Abebe Kebede',
            'hire_date' => '2026-01-01',
        ]);
        $employeeId = $emp->id;
    });

    Sanctum::actingAs($engineer);

    // 1. Delta pull returns compact payload
    $delta = $this->getJson("/api/v1/mobile/sync/delta?project_id={$projectId}")
        ->assertOk()
        ->json('data');

    expect($delta['projects'])->toHaveCount(1)
        ->and($delta['tasks'])->toHaveCount(1)
        ->and($delta['server_time'])->not->toBeEmpty();

    // 2. Push queued offline actions (task progress, daily report, attendance, snag, incident)
    $futureTs = now()->addMinute()->toIso8601String();
    $pushPayload = [
        'actions' => [
            [
                'client_action_id' => 'act-task-1',
                'action_type' => 'task.progress',
                'client_timestamp' => $futureTs,
                'payload' => ['wbs_item_id' => $taskId, 'progress_percent' => 75],
            ],
            [
                'client_action_id' => 'act-report-1',
                'action_type' => 'daily_report.create',
                'client_timestamp' => $futureTs,
                'payload' => [
                    'project_id' => $projectId,
                    'report_date' => '2026-12-09',
                    'weather' => 'sunny',
                    'workforce_count' => 18,
                    'work_done' => 'Poured 12 columns',
                ],
            ],
            [
                'client_action_id' => 'act-att-1',
                'action_type' => 'attendance.checkin',
                'client_timestamp' => $futureTs,
                'payload' => [
                    'project_id' => $projectId,
                    'employee_id' => $employeeId,
                    'attendance_date' => '2026-12-09',
                    'method' => 'gps',
                    'latitude' => 9.0192,
                    'longitude' => 38.7525,
                ],
            ],
            [
                'client_action_id' => 'act-snag-1',
                'action_type' => 'snag.create',
                'client_timestamp' => $futureTs,
                'payload' => [
                    'project_id' => $projectId,
                    'title' => 'Honeycombing on C4',
                    'location' => 'Grid B2',
                ],
            ],
            [
                'client_action_id' => 'act-inc-1',
                'action_type' => 'incident.create',
                'client_timestamp' => $futureTs,
                'payload' => [
                    'project_id' => $projectId,
                    'description' => 'Near miss scaffolding',
                    'severity' => 'minor',
                ],
            ],
        ],
    ];

    $res = $this->postJson('/api/v1/mobile/sync/push', $pushPayload)
        ->assertOk()
        ->json('data.results');

    expect(collect($res)->pluck('status')->unique()->all())->toBe(['applied']);

    // 3. Replaying the same client_action_id is idempotent
    $replay = $this->postJson('/api/v1/mobile/sync/push', ['actions' => [$pushPayload['actions'][0]]])
        ->assertOk()
        ->json('data.results.0');

    expect($replay['idempotent_replay'])->toBeTrue();

    // 4. Stale client timestamp triggers conflict detection
    $conflict = $this->postJson('/api/v1/mobile/sync/push', [
        'actions' => [[
            'client_action_id' => 'act-task-stale',
            'action_type' => 'task.progress',
            'client_timestamp' => now()->subHour()->toIso8601String(),
            'payload' => ['wbs_item_id' => $taskId, 'progress_percent' => 25],
        ]],
    ])->assertOk()->json('data.results.0');

    expect($conflict['status'])->toBe('conflict');

    app(TenantContext::class)->runAs($company->id, function () use ($taskId): void {
        expect((float) WbsItem::findOrFail($taskId)->progress_percent)->toBe(75.0)
            ->and(DailySiteReport::count())->toBe(1)
            ->and(SnagItem::count())->toBe(1)
            ->and(SafetyIncident::count())->toBe(1);
    });
});

it('supports resumable chunked uploads with geotag metadata and push token registration', function () {
    Storage::fake('local');
    Storage::fake('public');

    ['company' => $company, 'user' => $engineer] = createCompanyWithUser('Upload Co', 'Site Engineer');
    $taskId = null;

    app(TenantContext::class)->runAs($company->id, function () use ($company, &$taskId): void {
        $project = Project::create(['company_id' => $company->id, 'code' => 'PRJ-UP', 'name' => 'Upload Project']);
        $task = WbsItem::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'code' => '1.1',
            'title' => 'Photo Task',
            'node_type' => WbsItem::TYPE_TASK,
        ]);
        $taskId = $task->id;
    });

    Sanctum::actingAs($engineer);

    $part1 = str_repeat('A', 2048);
    $part2 = str_repeat('B', 1024);

    $init = $this->postJson('/api/v1/mobile/uploads/init', [
        'original_name' => 'site-photo.jpg',
        'mime_type' => 'image/jpeg',
        'total_size' => strlen($part1 . $part2),
        'chunk_size' => 2048,
        'attachable_type' => WbsItem::class,
        'attachable_id' => $taskId,
        'meta' => ['latitude' => 9.0192, 'longitude' => 38.7525, 'captured_at' => '2026-12-09T10:00:00Z'],
    ])->assertCreated()->json('data');

    expect($init['total_chunks'])->toBe(2);

    $uuid = $init['upload_uuid'];

    $this->postJson("/api/v1/mobile/uploads/{$uuid}/chunk", [
        'chunk_index' => 0,
        'data' => base64_encode($part1),
    ])->assertOk();

    $this->postJson("/api/v1/mobile/uploads/{$uuid}/chunk", [
        'chunk_index' => 1,
        'data' => base64_encode($part2),
    ])->assertOk();

    $completed = $this->postJson("/api/v1/mobile/uploads/{$uuid}/complete")
        ->assertOk()
        ->json('data');

    expect($completed['upload']['status'])->toBe('completed')
        ->and($completed['attachment']['size'])->toBe(3072)
        ->and($completed['attachment']['meta']['latitude'])->toBe(9.0192);

    $this->postJson('/api/v1/mobile/push-tokens', [
        'device_id' => 'pixel-8-001',
        'platform' => 'android',
        'fcm_token' => 'fcm-token-xyz',
    ])->assertOk();

    app(TenantContext::class)->runAs($company->id, function (): void {
        expect(Attachment::count())->toBe(1)
            ->and(DevicePushToken::count())->toBe(1);
    });
});
