<?php

use App\Models\ContractDocument;
use App\Models\Document;
use App\Models\DocumentDownloadLog;
use App\Models\DocumentFolder;
use App\Models\Drawing;
use App\Models\FolderPermission;
use App\Models\Project;
use App\Models\ShareLink;
use App\Notifications\ContractDocumentExpiryNotification;
use App\Services\DocumentService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('marks only the latest drawing revision as current and supports transmittals', function () {
    Storage::fake('public');
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Drawing Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $pm): void {
        $project = Project::create([
            'company_id' => $company->id,
            'code' => 'PRJ-DMS-1',
            'name' => 'Bole Tower',
            'project_manager_id' => $pm->id,
        ]);

        $drawing = Drawing::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'drawing_number' => 'STR-101',
            'title' => 'Foundation Layout',
            'discipline' => 'structural',
            'created_by' => $pm->id,
        ]);

        $service = app(DocumentService::class);
        $revA = $service->addDrawingRevision($drawing, ['revision_code' => 'Rev A'], ['original_name' => 'str-101-a.pdf', 'content' => 'A'], $pm);
        $revB = $service->addDrawingRevision($drawing, ['revision_code' => 'Rev B'], ['original_name' => 'str-101-b.pdf', 'content' => 'B'], $pm);
        $revC = $service->addDrawingRevision($drawing, ['revision_code' => 'Rev C'], ['original_name' => 'str-101-c.pdf', 'content' => 'C'], $pm);

        expect($revA->fresh()->is_current)->toBeFalse()
            ->and($revA->fresh()->status)->toBe('superseded')
            ->and($revA->fresh()->superseded_at)->not->toBeNull()
            ->and($revB->fresh()->is_current)->toBeFalse()
            ->and($revB->fresh()->status)->toBe('superseded')
            ->and($revC->fresh()->is_current)->toBeTrue()
            ->and($revC->fresh()->status)->toBe('current')
            ->and($drawing->fresh()->current_revision_id)->toBe($revC->id)
            ->and($drawing->fresh()->current_revision_code)->toBe('Rev C')
            ->and($drawing->revisions()->where('is_current', true)->count())->toBe(1);

        $transmittal = $service->createTransmittal($project, [
            'transmittal_number' => 'TR-001',
            'subject' => 'Issued For Construction Foundation',
            'recipient_name' => 'Site Consultant',
            'recipient_email' => 'consultant@example.com',
        ], [
            ['itemable_type' => $revC::class, 'itemable_id' => $revC->id, 'copies' => 2],
        ], $pm);

        expect($transmittal->items)->toHaveCount(1);
    });
});

it('supports document check-out/in, logs every authenticated and share-link download, and enforces share expiry', function () {
    Storage::fake('public');
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Doc Co', 'Project Manager');
    $engineer = addUserToCompany($company, 'Site Engineer');

    $version2Id = null;
    $shareToken = null;

    app(TenantContext::class)->runAs($company->id, function () use ($company, $pm, $engineer, &$version2Id, &$shareToken): void {
        $project = Project::create([
            'company_id' => $company->id,
            'code' => 'PRJ-DMS-2',
            'name' => 'Addis Hub',
            'project_manager_id' => $pm->id,
        ]);

        $folder = DocumentFolder::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'name' => 'Specifications',
            'slug' => 'specifications',
            'created_by' => $pm->id,
        ]);

        $service = app(DocumentService::class);
        $doc = $service->createDocument([
            'project_id' => $project->id,
            'folder_id' => $folder->id,
            'document_number' => 'SPEC-001',
            'title' => 'Concrete Mix Specification',
            'tags' => ['concrete', 'structural'],
        ], ['original_name' => 'spec-v1.pdf', 'mime_type' => 'application/pdf', 'content' => '%PDF-1.4 v1'], $pm);

        $service->checkOut($doc, $pm);

        expect(fn () => $service->checkIn($doc->fresh(), $engineer, ['original_name' => 'spec-v2.pdf', 'content' => 'v2']))
            ->toThrow(InvalidArgumentException::class);

        $v2 = $service->checkIn($doc->fresh(), $pm, ['original_name' => 'spec-v2.pdf', 'mime_type' => 'application/pdf', 'content' => '%PDF-1.4 v2'], 'Updated slump test');
        $version2Id = $v2->id;

        expect($doc->fresh()->current_version_number)->toBe(2)
            ->and($doc->fresh()->checked_out_by)->toBeNull();

        $link = $service->createShareLink($doc->fresh(), [
            'recipient_name' => 'Client Rep',
            'expires_at' => now()->addDays(3)->toIso8601String(),
            'can_download' => true,
        ], $pm);
        $shareToken = $link->token;
    });

    Sanctum::actingAs($pm);

    $this->get("/api/v1/dms/document-versions/{$version2Id}/preview")
        ->assertOk();

    $this->get("/api/v1/dms/document-versions/{$version2Id}/download")
        ->assertOk();

    $this->get("/api/v1/share-links/{$shareToken}/download")
        ->assertOk();

    app(TenantContext::class)->runAs($company->id, function () use ($version2Id, $shareToken, $pm): void {
        $logs = DocumentDownloadLog::query()->where('downloadable_id', $version2Id)->get();
        expect($logs)->toHaveCount(2)
            ->and($logs->where('user_id', $pm->id)->count())->toBe(1)
            ->and($logs->whereNotNull('share_link_id')->count())->toBe(1);

        $link = ShareLink::where('token', $shareToken)->firstOrFail();
        expect($link->download_count)->toBe(1);

        $link->update(['expires_at' => now()->subMinute()]);
    });

    $this->getJson("/api/v1/share-links/{$shareToken}/download")
        ->assertStatus(410);
});

it('enforces folder role permissions, sends contract expiry reminders, and supports full-text search', function () {
    Storage::fake('public');
    Notification::fake();

    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Contract Co', 'Project Manager');
    $client = addUserToCompany($company, 'Client');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $pm, $client): void {
        $project = Project::create([
            'company_id' => $company->id,
            'code' => 'PRJ-DMS-3',
            'name' => 'Kazanchis Plaza',
            'project_manager_id' => $pm->id,
        ]);

        $folder = DocumentFolder::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'name' => 'Confidential Bonds',
            'slug' => 'confidential-bonds',
            'created_by' => $pm->id,
        ]);

        FolderPermission::create([
            'company_id' => $company->id,
            'folder_id' => $folder->id,
            'role_name' => 'Project Manager',
            'can_view' => true,
            'can_upload' => true,
            'can_edit' => true,
        ]);

        FolderPermission::create([
            'company_id' => $company->id,
            'folder_id' => $folder->id,
            'role_name' => 'Client',
            'can_view' => false,
            'can_upload' => false,
        ]);

        $service = app(DocumentService::class);
        expect($service->canUserAccessFolder($pm, $folder, 'view'))->toBeTrue()
            ->and($service->canUserAccessFolder($client, $folder, 'view'))->toBeFalse();

        $service->createDocument([
            'project_id' => $project->id,
            'folder_id' => $folder->id,
            'document_number' => 'DOC-900',
            'title' => 'Geotechnical Soil Investigation',
            'description' => 'Borehole log and bearing capacity report',
        ], ['original_name' => 'geo.pdf', 'content' => 'geo'], $pm);

        $contract = ContractDocument::create([
            'company_id' => $company->id,
            'project_id' => $project->id,
            'title' => 'Performance Guarantee Bond',
            'reference_number' => 'BND-2026-01',
            'doc_type' => 'performance_bond',
            'issuer' => 'Commercial Bank of Ethiopia',
            'expiry_date' => now()->addDays(10)->toDateString(),
            'reminder_days_before' => 30,
            'created_by' => $pm->id,
        ]);

        $sent = $service->sendExpiryReminders($company->id);
        expect($sent)->toBe(1)
            ->and($contract->fresh()->status)->toBe('expiring_soon');

        Notification::assertSentTo($pm, ContractDocumentExpiryNotification::class);

        $search = $service->search('Geotechnical', $project->id);
        expect($search['documents'])->toHaveCount(1);
    });
});
