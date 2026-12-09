<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContractDocument;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\DocumentVersion;
use App\Models\Drawing;
use App\Models\DrawingRevision;
use App\Models\FolderPermission;
use App\Models\Project;
use App\Models\ShareLink;
use App\Services\DocumentService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DocumentManagementController extends Controller
{
    public function __construct(
        private readonly DocumentService $documentService,
    ) {}

    public function storeFolder(Request $request): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validate([
            'project_id' => ['nullable', 'exists:projects,id'],
            'parent_id' => ['nullable', 'exists:document_folders,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $folder = DocumentFolder::create([
            ...$validated,
            'slug' => Str::slug($validated['name']) . '-' . Str::random(4),
            'created_by' => $request->user()->id,
        ]);

        return ApiResponse::success($folder, 'Folder created.', 201);
    }

    public function setFolderPermission(Request $request, DocumentFolder $folder): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validate([
            'role_name' => ['required', 'string', 'max:64'],
            'can_view' => ['boolean'],
            'can_upload' => ['boolean'],
            'can_edit' => ['boolean'],
            'can_delete' => ['boolean'],
        ]);

        $permission = FolderPermission::updateOrCreate(
            ['folder_id' => $folder->id, 'role_name' => $validated['role_name']],
            [
                'company_id' => $folder->company_id,
                'can_view' => $validated['can_view'] ?? true,
                'can_upload' => $validated['can_upload'] ?? false,
                'can_edit' => $validated['can_edit'] ?? false,
                'can_delete' => $validated['can_delete'] ?? false,
            ]
        );

        return ApiResponse::success($permission, 'Folder permissions updated.');
    }

    public function indexDocuments(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Document::class);

        $documents = Document::query()
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->when($request->filled('folder_id'), fn ($q) => $q->where('folder_id', $request->integer('folder_id')))
            ->with(['currentVersion', 'folder', 'checkedOutBy:id,name'])
            ->latest()
            ->get()
            ->filter(fn (Document $doc) => $doc->folder === null || $this->documentService->canUserAccessFolder($request->user(), $doc->folder, 'view'))
            ->values();

        return ApiResponse::success($documents);
    }

    public function storeDocument(Request $request): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validate([
            'project_id' => ['nullable', 'exists:projects,id'],
            'folder_id' => ['nullable', 'exists:document_folders,id'],
            'document_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:48'],
            'tags' => ['nullable', 'array'],
            'description' => ['nullable', 'string'],
            'search_content' => ['nullable', 'string'],
            'change_notes' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'max:51200'],
            'original_name' => ['nullable', 'string'],
            'mime_type' => ['nullable', 'string'],
            'content' => ['nullable', 'string'],
        ]);

        if (! empty($validated['folder_id'])) {
            $folder = DocumentFolder::findOrFail($validated['folder_id']);
            if (! $this->documentService->canUserAccessFolder($request->user(), $folder, 'upload')) {
                return ApiResponse::error('You do not have upload permission for this folder.', 'FORBIDDEN', 403);
            }
        }

        $fileInput = $request->hasFile('file')
            ? $request->file('file')
            : [
                'original_name' => $validated['original_name'] ?? ($validated['document_number'] . '.pdf'),
                'mime_type' => $validated['mime_type'] ?? 'application/pdf',
                'content' => $validated['content'] ?? '%PDF-1.4 sample',
            ];

        $document = $this->documentService->createDocument($validated, $fileInput, $request->user());

        return ApiResponse::success($document, 'Document created.', 201);
    }

    public function checkOut(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);

        $updated = $this->documentService->checkOut($document, $request->user());

        return ApiResponse::success($updated, 'Document checked out.');
    }

    public function checkIn(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);

        $validated = $request->validate([
            'change_notes' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'max:51200'],
            'original_name' => ['nullable', 'string'],
            'mime_type' => ['nullable', 'string'],
            'content' => ['nullable', 'string'],
        ]);

        $fileInput = $request->hasFile('file')
            ? $request->file('file')
            : [
                'original_name' => $validated['original_name'] ?? ($document->document_number . '-v' . ($document->current_version_number + 1) . '.pdf'),
                'mime_type' => $validated['mime_type'] ?? 'application/pdf',
                'content' => $validated['content'] ?? '%PDF-1.4 updated',
            ];

        $version = $this->documentService->checkIn($document, $request->user(), $fileInput, $validated['change_notes'] ?? null);

        return ApiResponse::success($version, 'Document checked in with new version.', 201);
    }

    public function downloadDocumentVersion(Request $request, DocumentVersion $version): Response
    {
        Gate::authorize('view', $version->document);

        $this->documentService->logDownload(
            $version,
            $request->user(),
            null,
            $request->ip(),
            $request->userAgent()
        );

        if (! Storage::disk($version->disk)->exists($version->path)) {
            return response()->json([
                'success' => true,
                'message' => 'Download logged.',
                'data' => ['version_id' => $version->id, 'original_name' => $version->original_name],
            ]);
        }

        return Storage::disk($version->disk)->download($version->path, $version->original_name);
    }

    public function previewDocumentVersion(Request $request, DocumentVersion $version): Response
    {
        Gate::authorize('view', $version->document);

        if (! $version->isPreviewable()) {
            return ApiResponse::error('Preview is only supported for PDF and image files.', 'UNSUPPORTED_PREVIEW', 422);
        }

        if (! Storage::disk($version->disk)->exists($version->path)) {
            return ApiResponse::success([
                'version_id' => $version->id,
                'original_name' => $version->original_name,
                'mime_type' => $version->mime_type,
                'previewable' => true,
            ]);
        }

        return response()->file(
            Storage::disk($version->disk)->path($version->path),
            ['Content-Type' => $version->mime_type, 'Content-Disposition' => 'inline; filename="' . $version->original_name . '"']
        );
    }

    public function indexDrawings(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Drawing::class);

        $drawings = Drawing::query()
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->with(['currentRevision', 'revisions'])
            ->orderBy('drawing_number')
            ->get();

        return ApiResponse::success($drawings);
    }

    public function storeDrawing(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', Drawing::class);

        $validated = $request->validate([
            'folder_id' => ['nullable', 'exists:document_folders,id'],
            'drawing_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'discipline' => ['nullable', 'string', 'max:48'],
            'scale' => ['nullable', 'string', 'max:32'],
            'sheet_size' => ['nullable', 'string', 'max:16'],
            'status' => ['nullable', 'string', 'max:32'],
        ]);

        $drawing = Drawing::create([
            ...$validated,
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'created_by' => $request->user()->id,
        ]);

        return ApiResponse::success($drawing, 'Drawing registered.', 201);
    }

    public function addDrawingRevision(Request $request, Drawing $drawing): JsonResponse
    {
        Gate::authorize('update', $drawing);

        $validated = $request->validate([
            'revision_code' => ['required', 'string', 'max:24'],
            'notes' => ['nullable', 'string'],
            'issued_date' => ['nullable', 'date'],
            'file' => ['nullable', 'file', 'max:51200'],
            'original_name' => ['nullable', 'string'],
            'mime_type' => ['nullable', 'string'],
            'content' => ['nullable', 'string'],
        ]);

        $fileInput = $request->hasFile('file')
            ? $request->file('file')
            : [
                'original_name' => $validated['original_name'] ?? ($drawing->drawing_number . '-' . $validated['revision_code'] . '.pdf'),
                'mime_type' => $validated['mime_type'] ?? 'application/pdf',
                'content' => $validated['content'] ?? '%PDF-1.4 drawing',
            ];

        $revision = $this->documentService->addDrawingRevision($drawing, $validated, $fileInput, $request->user());

        return ApiResponse::success($revision, 'Drawing revision issued.', 201);
    }

    public function downloadDrawingRevision(Request $request, DrawingRevision $revision): Response
    {
        Gate::authorize('view', $revision->drawing);

        $this->documentService->logDownload(
            $revision,
            $request->user(),
            null,
            $request->ip(),
            $request->userAgent()
        );

        if (! Storage::disk($revision->disk)->exists($revision->path)) {
            return response()->json([
                'success' => true,
                'message' => 'Download logged.',
                'data' => ['revision_id' => $revision->id, 'original_name' => $revision->original_name],
            ]);
        }

        return Storage::disk($revision->disk)->download($revision->path, $revision->original_name);
    }

    public function previewDrawingRevision(Request $request, DrawingRevision $revision): Response
    {
        Gate::authorize('view', $revision->drawing);

        if (! $revision->isPreviewable()) {
            return ApiResponse::error('Preview is only supported for PDF and image files.', 'UNSUPPORTED_PREVIEW', 422);
        }

        if (! Storage::disk($revision->disk)->exists($revision->path)) {
            return ApiResponse::success([
                'revision_id' => $revision->id,
                'original_name' => $revision->original_name,
                'mime_type' => $revision->mime_type,
                'previewable' => true,
            ]);
        }

        return response()->file(
            Storage::disk($revision->disk)->path($revision->path),
            ['Content-Type' => $revision->mime_type, 'Content-Disposition' => 'inline; filename="' . $revision->original_name . '"']
        );
    }

    public function storeTransmittal(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', Drawing::class);

        $validated = $request->validate([
            'transmittal_number' => ['required', 'string', 'max:64'],
            'subject' => ['required', 'string', 'max:255'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_email' => ['nullable', 'email'],
            'recipient_company' => ['nullable', 'string', 'max:255'],
            'purpose' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.itemable_type' => ['required', 'string'],
            'items.*.itemable_id' => ['required', 'integer'],
            'items.*.copies' => ['nullable', 'integer', 'min:1'],
        ]);

        $transmittal = $this->documentService->createTransmittal($project, $validated, $validated['items'], $request->user());

        return ApiResponse::success($transmittal, 'Transmittal issued.', 201);
    }

    public function storeContractDocument(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validate([
            'document_id' => ['nullable', 'exists:documents,id'],
            'title' => ['required', 'string', 'max:255'],
            'reference_number' => ['required', 'string', 'max:64'],
            'doc_type' => ['required', 'in:contract,insurance,performance_bond,advance_payment_bond,permit,license,warranty'],
            'issuer' => ['nullable', 'string', 'max:255'],
            'issue_date' => ['nullable', 'date'],
            'effective_date' => ['nullable', 'date'],
            'expiry_date' => ['required', 'date'],
            'reminder_days_before' => ['nullable', 'integer', 'min:1', 'max:365'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:8'],
            'notes' => ['nullable', 'string'],
        ]);

        $contractDoc = ContractDocument::create([
            ...$validated,
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'created_by' => $request->user()->id,
        ]);

        return ApiResponse::success($contractDoc, 'Contract document saved.', 201);
    }

    public function runExpiryReminders(Request $request): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $count = $this->documentService->sendExpiryReminders($request->user()->company_id);

        return ApiResponse::success(['notifications_sent' => $count], 'Expiry reminders processed.');
    }

    public function createShareLink(Request $request): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validate([
            'shareable_type' => ['required', 'in:document,document_version,drawing,drawing_revision'],
            'shareable_id' => ['required', 'integer'],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'recipient_email' => ['nullable', 'email'],
            'can_download' => ['boolean'],
            'expires_at' => ['required', 'date', 'after:now'],
            'max_downloads' => ['nullable', 'integer', 'min:1'],
        ]);

        $modelClass = match ($validated['shareable_type']) {
            'document' => Document::class,
            'document_version' => DocumentVersion::class,
            'drawing' => Drawing::class,
            'drawing_revision' => DrawingRevision::class,
        };

        $shareable = $modelClass::findOrFail($validated['shareable_id']);
        $link = $this->documentService->createShareLink($shareable, $validated, $request->user());

        return ApiResponse::success($link, 'Share link created.', 201);
    }

    public function accessShareLink(string $token): JsonResponse
    {
        $link = ShareLink::withoutGlobalScopes()->where('token', $token)->firstOrFail();

        if (! $link->isAccessible()) {
            return ApiResponse::error('This share link has expired or been revoked.', 'SHARE_LINK_EXPIRED', 410);
        }

        return ApiResponse::success([
            'token' => $link->token,
            'recipient_name' => $link->recipient_name,
            'can_download' => $link->can_download,
            'expires_at' => $link->expires_at->toIso8601String(),
            'shareable' => $link->shareable()->withoutGlobalScopes()->first(),
        ]);
    }

    public function downloadShareLink(Request $request, string $token): Response
    {
        $link = ShareLink::withoutGlobalScopes()->where('token', $token)->firstOrFail();

        if (! $link->isAccessible() || ! $link->can_download) {
            return ApiResponse::error('This share link is expired, revoked, or download is disabled.', 'SHARE_LINK_EXPIRED', 410);
        }

        $target = $link->shareable()->withoutGlobalScopes()->firstOrFail();
        if ($target instanceof Document) {
            $target = $target->currentVersion()->withoutGlobalScopes()->firstOrFail();
        } elseif ($target instanceof Drawing) {
            $target = $target->currentRevision()->withoutGlobalScopes()->firstOrFail();
        }

        $this->documentService->logDownload(
            $target,
            null,
            $link,
            $request->ip(),
            $request->userAgent()
        );

        if (! Storage::disk($target->disk)->exists($target->path)) {
            return response()->json([
                'success' => true,
                'message' => 'Shared download logged.',
                'data' => ['original_name' => $target->original_name],
            ]);
        }

        return Storage::disk($target->disk)->download($target->path, $target->original_name);
    }

    public function search(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Document::class);

        $validated = $request->validate([
            'q' => ['required', 'string', 'min:1'],
            'project_id' => ['nullable', 'integer'],
        ]);

        $results = $this->documentService->search($validated['q'], $validated['project_id'] ?? null);

        return ApiResponse::success($results);
    }
}
