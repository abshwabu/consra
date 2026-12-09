<?php

use App\Models\Account;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\CostCode;
use App\Models\DailySiteReport;
use App\Models\DocumentFolder;
use App\Models\FolderPermission;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\ProjectRisk;
use App\Models\SavedReport;
use App\Models\WbsItem;
use App\Notifications\ScheduledReportNotification;
use App\Services\DocumentService;
use App\Services\PostingService;
use App\Services\ReportingService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('computes EVM formulas and reconciles PV/EV with schedule and AC with the general ledger', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('EVM Co', 'Owner');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $owner): void {
        $project = Project::create([
            'company_id' => $company->id,
            'code' => 'PRJ-EVM-1',
            'name' => 'EVM Tower',
            'contract_value' => 120000,
            'planned_start_date' => '2026-12-01',
            'planned_end_date' => '2026-12-20',
            'project_manager_id' => $owner->id,
        ]);

        ProjectBudget::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'version' => 1,
            'name' => 'Approved Baseline Budget',
            'status' => 'approved',
            'is_current' => true,
            'total_budget' => 100000,
            'created_by' => $owner->id,
        ]);

        WbsItem::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'code' => '1.1',
            'title' => 'Substructure',
            'node_type' => WbsItem::TYPE_TASK,
            'planned_start_date' => '2026-12-01',
            'planned_end_date' => '2026-12-10',
            'budget_amount' => 60000,
            'progress_percent' => 100,
            'status' => 'done',
        ]);

        WbsItem::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'code' => '1.2',
            'title' => 'Superstructure',
            'node_type' => WbsItem::TYPE_TASK,
            'planned_start_date' => '2026-12-11',
            'planned_end_date' => '2026-12-20',
            'budget_amount' => 40000,
            'progress_percent' => 0,
            'status' => 'not_started',
        ]);

        // Post 50,000 actual cost to the General Ledger
        $cash = Account::query()->where('code', '1010')->firstOrFail();
        $expense = Account::query()->where('code', '5000')->firstOrFail();
        $costCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();

        app(PostingService::class)->postJournal([
            'entry_date' => '2026-12-09',
            'description' => 'Site concrete cost',
        ], [
            ['account_id' => $expense->id, 'project_id' => $project->id, 'cost_code_id' => $costCode->id, 'debit' => 50000],
            ['account_id' => $cash->id, 'credit' => 50000],
        ], $owner);

        $reporting = app(ReportingService::class);
        $evm = $reporting->earnedValue($project, '2026-12-10');

        expect($evm['bac'])->toBe(100000.0)
            ->and($evm['pv'])->toBe(60000.0)
            ->and($evm['ev'])->toBe(60000.0)
            ->and($evm['ac'])->toBe(50000.0)
            ->and($evm['sv'])->toBe(0.0)
            ->and($evm['cv'])->toBe(10000.0)
            ->and($evm['spi'])->toBe(1.0)
            ->and($evm['cpi'])->toBe(1.2)
            ->and($evm['eac'])->toBe(83333.33)
            ->and($evm['etc'])->toBe(33333.33)
            ->and($evm['vac'])->toBe(16666.67)
            ->and($evm['s_curve'])->not->toBeEmpty();

        $health = $reporting->projectHealth($project, '2026-12-10');
        expect($health['indicators']['schedule'])->toBe('green')
            ->and($health['indicators']['cost'])->toBe('green')
            ->and($health['indicators']['overall'])->toBe('green');
    });
});

it('scores risks, builds executive dashboard, and emails scheduled reports', function () {
    Notification::fake();

    ['company' => $company, 'user' => $owner] = createCompanyWithUser('Exec Co', 'Owner');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $owner): void {
        $project = Project::create([
            'company_id' => $company->id,
            'code' => 'PRJ-EXEC-1',
            'name' => 'Executive Plaza',
            'contract_value' => 500000,
            'project_manager_id' => $owner->id,
        ]);

        $risk = ProjectRisk::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'risk_code' => 'RSK-01',
            'title' => 'Steel Price Escalation',
            'category' => 'cost',
            'probability' => 4,
            'impact' => 5,
            'created_by' => $owner->id,
        ]);

        expect($risk->risk_score)->toBe(20)
            ->and($risk->severity)->toBe('critical');

        $reporting = app(ReportingService::class);
        $exec = $reporting->executiveDashboard();

        expect($exec['project_count'])->toBe(1)
            ->and($exec['profitability_ranking'])->toHaveCount(1);

        $savedReport = SavedReport::create([
            'company_id' => $company->id,
            'name' => 'Weekly Executive Summary',
            'report_type' => 'executive',
            'format' => 'xlsx',
            'schedule_frequency' => 'weekly',
            'recipients' => ['ceo@example.com'],
            'created_by' => $owner->id,
        ]);

        $sent = $reporting->runScheduledReports($company->id);
        expect($sent)->toBe(1)
            ->and($savedReport->fresh()->last_run_at)->not->toBeNull();

        Notification::assertSentOnDemand(ScheduledReportNotification::class);
    });
});

it('exposes only whitelisted data on the client portal', function () {
    Storage::fake('public');

    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Portal Co', 'Project Manager');
    $clientUser = addUserToCompany($company, 'Client');
    $projectId = null;

    app(TenantContext::class)->runAs($company->id, function () use ($company, $pm, &$projectId): void {
        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CL-ERA',
            'name' => 'Ethiopian Roads Authority',
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'code' => 'PRJ-PORTAL',
            'name' => 'Ring Road Upgrade',
            'site_location' => 'Addis Ababa',
            'contract_value' => 9999999,
            'progress_percent' => 42.5,
            'project_manager_id' => $pm->id,
        ]);
        $projectId = $project->id;

        ClientInvoice::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'client_id' => $client->id,
            'invoice_number' => 'INV-CL-001',
            'invoice_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'gross_amount' => 100000,
            'retention_percent' => 10,
            'vat_rate' => 15,
            'status' => 'issued',
        ]);

        $secretFolder = DocumentFolder::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'name' => 'Internal Margins',
            'slug' => 'internal-margins',
            'created_by' => $pm->id,
        ]);

        FolderPermission::create([
            'company_id' => $company->id,
            'folder_id' => $secretFolder->id,
            'role_name' => 'Client',
            'can_view' => false,
        ]);

        $docService = app(DocumentService::class);
        $docService->createDocument([
            'project_id' => $project->id,
            'folder_id' => $secretFolder->id,
            'document_number' => 'INT-SECRET',
            'title' => 'Internal Cost Margin Sheet',
        ], ['original_name' => 'secret.pdf', 'content' => 'secret'], $pm);

        $docService->createDocument([
            'project_id' => $project->id,
            'document_number' => 'PUB-001',
            'title' => 'Monthly Progress Summary',
        ], ['original_name' => 'public.pdf', 'content' => 'public'], $pm);

        $report = DailySiteReport::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'submitted_by' => $pm->id,
            'report_date' => '2026-12-08',
            'weather' => 'sunny',
            'work_done' => 'Asphalt laying',
        ]);

        Attachment::create([
            'company_id' => $company->id,
            'attachable_type' => DailySiteReport::class,
            'attachable_id' => $report->id,
            'uploaded_by' => $pm->id,
            'disk' => 'public',
            'path' => 'companies/1/site-photo.jpg',
            'original_name' => 'site-photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 12345,
        ]);
    });

    Sanctum::actingAs($clientUser);

    $response = $this->getJson("/api/v1/client-portal/projects/{$projectId}")
        ->assertOk()
        ->json('data');

    expect($response['project'])->not->toHaveKey('contract_value')
        ->and($response['project']['progress_percent'])->toBe(42.5)
        ->and($response['invoices'])->toHaveCount(1)
        ->and($response['photos'])->toHaveCount(1)
        ->and(collect($response['documents'])->pluck('document_number')->all())->toBe(['PUB-001']);
});
