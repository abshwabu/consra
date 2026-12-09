<?php

namespace App\Services;

use App\Models\ContractDocument;
use App\Models\Document;
use App\Models\DocumentDownloadLog;
use App\Models\DocumentFolder;
use App\Models\DocumentVersion;
use App\Models\Drawing;
use App\Models\DrawingRevision;
use App\Models\FolderPermission;
use App\Models\Project;
use App\Models\ShareLink;
use App\Models\Transmittal;
use App\Models\TransmittalItem;
use App\Models\User;
use App\Notifications\ContractDocumentExpiryNotification;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DocumentService
{
    public function canUserAccessFolder(User $user, DocumentFolder $folder, string $ability = 'view'): bool
    {
        if ($user->hasRole('Owner')) {
            return true;
        }

        $permissions = $folder->permissions()->get();
        if ($permissions->isEmpty()) {
            return match ($ability) {
                'view' => $user->can('documents.view'),
                default => $user->can('documents.manage'),
            };
        }

        $column = match ($ability) {
            'view' => 'can_view',
            'upload' => 'can_upload',
            'edit' => 'can_edit',
            'delete' => 'can_delete',
            default => 'can_view',
        };

        $userRoles = $user->getRoleNames()->all();

        return $permissions
            ->whereIn('role_name', $userRoles)
            ->contains(fn (FolderPermission $perm) => (bool) $perm->{$column});
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  UploadedFile|array<string, mixed>  $fileData
     */
    public function createDocument(array $data, UploadedFile|array $fileData, User $user): Document
    {
        return DB::transaction(function () use ($data, $fileData, $user): Document {
            $companyId = $data['company_id'] ?? $user->company_id;
            $stored = $this->storeFile($fileData, "companies/{$companyId}/documents");

            $document = Document::create([
                'company_id' => $companyId,
                'project_id' => $data['project_id'] ?? null,
                'folder_id' => $data['folder_id'] ?? null,
                'document_number' => $data['document_number'],
                'title' => $data['title'],
                'category' => $data['category'] ?? 'general',
                'tags' => $data['tags'] ?? [],
                'description' => $data['description'] ?? null,
                'search_content' => $this->buildSearchContent($data),
                'current_version_number' => 1,
                'created_by' => $user->id,
            ]);

            $version = DocumentVersion::create([
                'company_id' => $companyId,
                'document_id' => $document->id,
                'version_number' => 1,
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'original_name' => $stored['original_name'],
                'mime_type' => $stored['mime_type'],
                'size' => $stored['size'],
                'checksum' => $stored['checksum'],
                'change_notes' => $data['change_notes'] ?? 'Initial version',
                'is_current' => true,
                'uploaded_by' => $user->id,
            ]);

            $document->update(['current_version_id' => $version->id]);

            return $document->fresh(['currentVersion', 'versions']);
        });
    }

    public function checkOut(Document $document, User $user): Document
    {
        if ($document->checked_out_by !== null && $document->checked_out_by !== $user->id) {
            throw new InvalidArgumentException('Document is already checked out by another user.');
        }

        $document->update([
            'checked_out_by' => $user->id,
            'checked_out_at' => now(),
        ]);

        return $document->fresh();
    }

    /**
     * @param  UploadedFile|array<string, mixed>  $fileData
     */
    public function checkIn(Document $document, User $user, UploadedFile|array $fileData, ?string $changeNotes = null): DocumentVersion
    {
        if ($document->checked_out_by !== null && $document->checked_out_by !== $user->id) {
            throw new InvalidArgumentException('Document is checked out by another user and cannot be checked in.');
        }

        return DB::transaction(function () use ($document, $user, $fileData, $changeNotes): DocumentVersion {
            $nextNumber = ($document->versions()->max('version_number') ?? 0) + 1;
            $stored = $this->storeFile($fileData, "companies/{$document->company_id}/documents");

            DocumentVersion::query()
                ->where('document_id', $document->id)
                ->where('is_current', true)
                ->update(['is_current' => false]);

            $version = DocumentVersion::create([
                'company_id' => $document->company_id,
                'document_id' => $document->id,
                'version_number' => $nextNumber,
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'original_name' => $stored['original_name'],
                'mime_type' => $stored['mime_type'],
                'size' => $stored['size'],
                'checksum' => $stored['checksum'],
                'change_notes' => $changeNotes,
                'is_current' => true,
                'uploaded_by' => $user->id,
            ]);

            $document->update([
                'current_version_id' => $version->id,
                'current_version_number' => $nextNumber,
                'checked_out_by' => null,
                'checked_out_at' => null,
            ]);

            return $version;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  UploadedFile|array<string, mixed>  $fileData
     */
    public function addDrawingRevision(Drawing $drawing, array $data, UploadedFile|array $fileData, User $user): DrawingRevision
    {
        return DB::transaction(function () use ($drawing, $data, $fileData, $user): DrawingRevision {
            $nextNumber = ($drawing->revisions()->max('revision_number') ?? 0) + 1;
            $revisionCode = $data['revision_code'] ?? ('Rev ' . $nextNumber);
            $stored = $this->storeFile($fileData, "companies/{$drawing->company_id}/drawings");

            // Mark all prior revisions as superseded so only the latest revision is current.
            DrawingRevision::query()
                ->where('drawing_id', $drawing->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'status' => 'superseded',
                    'superseded_at' => now(),
                ]);

            $revision = DrawingRevision::create([
                'company_id' => $drawing->company_id,
                'drawing_id' => $drawing->id,
                'revision_code' => $revisionCode,
                'revision_number' => $nextNumber,
                'status' => 'current',
                'is_current' => true,
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'original_name' => $stored['original_name'],
                'mime_type' => $stored['mime_type'],
                'size' => $stored['size'],
                'notes' => $data['notes'] ?? null,
                'issued_date' => $data['issued_date'] ?? now()->toDateString(),
                'issued_by' => $user->id,
            ]);

            $drawing->update([
                'current_revision_id' => $revision->id,
                'current_revision_code' => $revision->revision_code,
            ]);

            return $revision;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $items
     */
    public function createTransmittal(Project $project, array $data, array $items, User $user): Transmittal
    {
        return DB::transaction(function () use ($project, $data, $items, $user): Transmittal {
            $transmittal = Transmittal::create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'transmittal_number' => $data['transmittal_number'],
                'subject' => $data['subject'],
                'recipient_name' => $data['recipient_name'],
                'recipient_email' => $data['recipient_email'] ?? null,
                'recipient_company' => $data['recipient_company'] ?? null,
                'purpose' => $data['purpose'] ?? 'for_construction',
                'status' => $data['status'] ?? 'sent',
                'sent_at' => ($data['status'] ?? 'sent') === 'sent' ? now() : null,
                'notes' => $data['notes'] ?? null,
                'sent_by' => $user->id,
            ]);

            foreach ($items as $item) {
                TransmittalItem::create([
                    'company_id' => $project->company_id,
                    'transmittal_id' => $transmittal->id,
                    'itemable_type' => $item['itemable_type'],
                    'itemable_id' => $item['itemable_id'],
                    'copies' => $item['copies'] ?? 1,
                    'notes' => $item['notes'] ?? null,
                ]);
            }

            return $transmittal->load('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createShareLink(Model $shareable, array $data, User $user): ShareLink
    {
        return ShareLink::create([
            'company_id' => $shareable->company_id ?? $user->company_id,
            'shareable_type' => $shareable::class,
            'shareable_id' => $shareable->id,
            'token' => Str::random(48),
            'recipient_name' => $data['recipient_name'] ?? null,
            'recipient_email' => $data['recipient_email'] ?? null,
            'can_download' => $data['can_download'] ?? true,
            'expires_at' => Carbon::parse($data['expires_at'] ?? now()->addDays(7)),
            'max_downloads' => $data['max_downloads'] ?? null,
            'created_by' => $user->id,
        ]);
    }

    public function logDownload(
        Model $downloadable,
        ?User $user = null,
        ?ShareLink $shareLink = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): DocumentDownloadLog {
        return DB::transaction(function () use ($downloadable, $user, $shareLink, $ipAddress, $userAgent): DocumentDownloadLog {
            if ($shareLink !== null) {
                $shareLink->increment('download_count');
            }

            return DocumentDownloadLog::create([
                'company_id' => $downloadable->company_id ?? $user?->company_id,
                'downloadable_type' => $downloadable::class,
                'downloadable_id' => $downloadable->id,
                'user_id' => $user?->id,
                'share_link_id' => $shareLink?->id,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent ? Str::limit($userAgent, 250) : null,
                'downloaded_at' => now(),
            ]);
        });
    }

    /**
     * @return array{documents: mixed, drawings: mixed, contracts: mixed}
     */
    public function search(string $query, ?int $projectId = null): array
    {
        $term = '%' . trim($query) . '%';

        $documents = Document::query()
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where(function ($q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('document_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('search_content', 'like', $term);
            })
            ->with('currentVersion')
            ->limit(25)
            ->get();

        $drawings = Drawing::query()
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where(function ($q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('drawing_number', 'like', $term)
                    ->orWhere('discipline', 'like', $term);
            })
            ->with('currentRevision')
            ->limit(25)
            ->get();

        $contracts = ContractDocument::query()
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where(function ($q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('reference_number', 'like', $term)
                    ->orWhere('issuer', 'like', $term);
            })
            ->limit(25)
            ->get();

        return [
            'documents' => $documents,
            'drawings' => $drawings,
            'contracts' => $contracts,
        ];
    }

    public function sendExpiryReminders(?int $companyId = null): int
    {
        $today = now()->startOfDay();
        $sent = 0;

        $contracts = ContractDocument::query()
            ->withoutGlobalScopes()
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->whereNotIn('status', ['renewed'])
            ->get();

        foreach ($contracts as $contract) {
            $windowStart = $contract->expiry_date->copy()->subDays($contract->reminder_days_before)->startOfDay();
            if ($today->lt($windowStart)) {
                continue;
            }

            $newStatus = $contract->expiry_date->lt($today) ? 'expired' : 'expiring_soon';
            $contract->update([
                'status' => $newStatus,
                'last_reminded_at' => now(),
            ]);

            $projectManager = $contract->project?->projectManager;
            if ($projectManager) {
                $projectManager->notify(new ContractDocumentExpiryNotification($contract));
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * @param  UploadedFile|array<string, mixed>  $fileData
     * @return array{disk: string, path: string, original_name: string, mime_type: string, size: int, checksum: string|null}
     */
    private function storeFile(UploadedFile|array $fileData, string $directory): array
    {
        if ($fileData instanceof UploadedFile) {
            $path = $fileData->store($directory, 'public');
            $content = @file_get_contents($fileData->getRealPath());

            return [
                'disk' => 'public',
                'path' => $path,
                'original_name' => $fileData->getClientOriginalName(),
                'mime_type' => $fileData->getClientMimeType() ?: 'application/octet-stream',
                'size' => (int) $fileData->getSize(),
                'checksum' => $content !== false ? hash('sha256', $content) : null,
            ];
        }

        $disk = $fileData['disk'] ?? 'public';
        $path = $fileData['path'] ?? ($directory . '/' . Str::uuid() . '.pdf');
        if (! empty($fileData['content'])) {
            Storage::disk($disk)->put($path, $fileData['content']);
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'original_name' => $fileData['original_name'] ?? basename($path),
            'mime_type' => $fileData['mime_type'] ?? 'application/pdf',
            'size' => (int) ($fileData['size'] ?? strlen((string) ($fileData['content'] ?? ''))),
            'checksum' => ! empty($fileData['content']) ? hash('sha256', (string) $fileData['content']) : ($fileData['checksum'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildSearchContent(array $data): string
    {
        $parts = [
            $data['document_number'] ?? '',
            $data['title'] ?? '',
            $data['description'] ?? '',
            $data['search_content'] ?? '',
            is_array($data['tags'] ?? null) ? implode(' ', $data['tags']) : '',
        ];

        return trim(implode(' ', array_filter($parts)));
    }
}
