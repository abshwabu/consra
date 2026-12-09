<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Attendance;
use App\Models\DailySiteReport;
use App\Models\Document;
use App\Models\MobileSyncAction;
use App\Models\Project;
use App\Models\PurchaseRequisition;
use App\Models\ResumableUpload;
use App\Models\SafetyIncident;
use App\Models\SnagItem;
use App\Models\User;
use App\Models\WbsItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class MobileSyncService
{
    public function __construct(
        private readonly ProgressRollupService $progressRollupService,
        private readonly StockService $stockService,
    ) {}

    /**
     * Low-bandwidth delta pull: returns only records changed since $since.
     *
     * @return array<string, mixed>
     */
    public function deltaPull(User $user, ?string $since = null, ?int $projectId = null): array
    {
        $sinceTime = $since ? CarbonImmutable::parse($since) : null;
        $serverTime = CarbonImmutable::now()->toIso8601String();

        $projects = Project::query()
            ->when($sinceTime, fn ($q) => $q->where('updated_at', '>', $sinceTime))
            ->when($projectId, fn ($q) => $q->where('id', $projectId))
            ->get(['id', 'code', 'name', 'status', 'progress_percent', 'site_location', 'updated_at']);

        $tasks = WbsItem::query()
            ->whereIn('node_type', [WbsItem::TYPE_TASK, WbsItem::TYPE_MILESTONE])
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($sinceTime, fn ($q) => $q->where('updated_at', '>', $sinceTime))
            ->get(['id', 'project_id', 'code', 'title', 'status', 'priority', 'progress_percent', 'due_date', 'updated_at']);

        $documents = Document::query()
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($sinceTime, fn ($q) => $q->where('updated_at', '>', $sinceTime))
            ->get(['id', 'project_id', 'document_number', 'title', 'category', 'current_version_id', 'current_version_number', 'updated_at']);

        $snags = SnagItem::query()
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($sinceTime, fn ($q) => $q->where('updated_at', '>', $sinceTime))
            ->get(['id', 'project_id', 'title', 'location', 'status', 'deadline', 'updated_at']);

        return [
            'server_time' => $serverTime,
            'roles' => $user->getRoleNames()->values()->all(),
            'projects' => $projects,
            'tasks' => $tasks,
            'documents' => $documents,
            'snags' => $snags,
        ];
    }

    /**
     * Process an offline action queue batch idempotently with conflict detection.
     *
     * @param  list<array<string, mixed>>  $actions
     * @return list<array<string, mixed>>
     */
    public function pushBatch(User $user, array $actions): array
    {
        $results = [];

        foreach ($actions as $action) {
            $clientActionId = (string) $action['client_action_id'];

            $existing = MobileSyncAction::query()
                ->where('user_id', $user->id)
                ->where('client_action_id', $clientActionId)
                ->first();

            if ($existing !== null) {
                $results[] = [
                    'client_action_id' => $clientActionId,
                    'status' => $existing->status,
                    'idempotent_replay' => true,
                    'result' => $existing->result,
                ];
                continue;
            }

            try {
                $outcome = DB::transaction(fn () => $this->applyAction($user, $action));

                $record = MobileSyncAction::create([
                    'company_id' => $user->company_id,
                    'user_id' => $user->id,
                    'client_action_id' => $clientActionId,
                    'action_type' => $action['action_type'],
                    'entity_type' => $outcome['entity_type'] ?? null,
                    'entity_id' => $outcome['entity_id'] ?? null,
                    'client_timestamp' => CarbonImmutable::parse($action['client_timestamp']),
                    'status' => $outcome['status'],
                    'payload' => $action['payload'] ?? [],
                    'result' => $outcome['result'] ?? [],
                    'processed_at' => now(),
                ]);

                $results[] = [
                    'client_action_id' => $clientActionId,
                    'status' => $record->status,
                    'idempotent_replay' => false,
                    'result' => $record->result,
                ];
            } catch (Throwable $e) {
                $results[] = [
                    'client_action_id' => $clientActionId,
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function initResumableUpload(User $user, array $data): ResumableUpload
    {
        $chunkSize = (int) ($data['chunk_size'] ?? 262144);
        $totalSize = (int) $data['total_size'];
        $totalChunks = max(1, (int) ceil($totalSize / max(1, $chunkSize)));

        return ResumableUpload::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'upload_uuid' => (string) Str::uuid(),
            'attachable_type' => $data['attachable_type'] ?? null,
            'attachable_id' => $data['attachable_id'] ?? null,
            'original_name' => $data['original_name'],
            'mime_type' => $data['mime_type'] ?? 'application/octet-stream',
            'total_size' => $totalSize,
            'chunk_size' => $chunkSize,
            'total_chunks' => $totalChunks,
            'received_chunks' => [],
            'status' => 'initiated',
            'meta' => $data['meta'] ?? [],
        ]);
    }

    public function appendChunk(ResumableUpload $upload, int $chunkIndex, string $binaryData): ResumableUpload
    {
        if ($chunkIndex < 0 || $chunkIndex >= $upload->total_chunks) {
            throw new InvalidArgumentException("Invalid chunk index {$chunkIndex}.");
        }

        $chunkDir = "chunks/{$upload->upload_uuid}";
        Storage::disk('local')->put("{$chunkDir}/{$chunkIndex}.part", $binaryData);

        $received = $upload->received_chunks ?? [];
        if (! in_array($chunkIndex, $received, true)) {
            $received[] = $chunkIndex;
            sort($received);
        }

        $upload->update([
            'received_chunks' => $received,
            'status' => 'uploading',
        ]);

        return $upload->fresh();
    }

    public function completeUpload(ResumableUpload $upload): array
    {
        $received = $upload->received_chunks ?? [];
        if (count($received) < $upload->total_chunks) {
            throw new InvalidArgumentException('Cannot complete upload: missing chunks.');
        }

        $assembled = '';
        for ($i = 0; $i < $upload->total_chunks; $i++) {
            $assembled .= Storage::disk('local')->get("chunks/{$upload->upload_uuid}/{$i}.part");
        }

        $finalPath = "companies/{$upload->company_id}/mobile-media/{$upload->upload_uuid}-{$upload->original_name}";
        Storage::disk('public')->put($finalPath, $assembled);
        Storage::disk('local')->deleteDirectory("chunks/{$upload->upload_uuid}");

        $upload->update([
            'status' => 'completed',
            'storage_path' => $finalPath,
            'completed_at' => now(),
        ]);

        $attachment = null;
        if ($upload->attachable_type && $upload->attachable_id) {
            $attachment = Attachment::create([
                'company_id' => $upload->company_id,
                'attachable_type' => $upload->attachable_type,
                'attachable_id' => $upload->attachable_id,
                'uploaded_by' => $upload->user_id,
                'disk' => 'public',
                'path' => $finalPath,
                'original_name' => $upload->original_name,
                'mime_type' => $upload->mime_type,
                'size' => strlen($assembled),
                'collection' => 'mobile_site',
                'meta' => $upload->meta ?? [],
            ]);
        }

        return [
            'upload' => $upload->fresh(),
            'attachment' => $attachment,
        ];
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>
     */
    private function applyAction(User $user, array $action): array
    {
        $type = $action['action_type'];
        $payload = $action['payload'] ?? [];
        $clientTs = CarbonImmutable::parse($action['client_timestamp']);

        return match ($type) {
            'task.progress' => $this->applyTaskProgress($payload, $clientTs, $action['conflict_strategy'] ?? 'reject_stale'),
            'daily_report.create' => $this->applyDailyReport($user, $payload),
            'attendance.checkin' => $this->applyAttendance($user, $payload),
            'material.request' => $this->applyMaterialRequest($user, $payload),
            'material.issue' => $this->applyMaterialIssue($user, $payload),
            'snag.create' => $this->applySnag($user, $payload),
            'incident.create' => $this->applyIncident($user, $payload),
            default => throw new InvalidArgumentException("Unsupported mobile sync action type: {$type}"),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyTaskProgress(array $payload, CarbonImmutable $clientTs, string $strategy): array
    {
        $task = WbsItem::findOrFail($payload['wbs_item_id']);

        if ($strategy !== 'client_wins' && $task->updated_at !== null && $task->updated_at->gt($clientTs)) {
            return [
                'status' => 'conflict',
                'entity_type' => WbsItem::class,
                'entity_id' => $task->id,
                'result' => [
                    'reason' => 'server_newer',
                    'server_updated_at' => $task->updated_at->toIso8601String(),
                    'server_progress_percent' => (float) $task->progress_percent,
                    'server_status' => $task->status,
                ],
            ];
        }

        $task->update([
            'progress_percent' => $payload['progress_percent'],
            'status' => $payload['status'] ?? ($payload['progress_percent'] >= 100 ? 'done' : 'in_progress'),
        ]);
        $this->progressRollupService->recalculate($task->project);

        return [
            'status' => 'applied',
            'entity_type' => WbsItem::class,
            'entity_id' => $task->id,
            'result' => ['progress_percent' => (float) $task->progress_percent, 'status' => $task->status],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyDailyReport(User $user, array $payload): array
    {
        $report = DailySiteReport::create([
            'company_id' => $user->company_id,
            'project_id' => $payload['project_id'],
            'submitted_by' => $user->id,
            'report_date' => $payload['report_date'],
            'weather' => $payload['weather'] ?? 'sunny',
            'workforce_count' => $payload['workforce_count'] ?? 0,
            'work_done' => $payload['work_done'],
            'issues' => $payload['issues'] ?? null,
        ]);

        return [
            'status' => 'applied',
            'entity_type' => DailySiteReport::class,
            'entity_id' => $report->id,
            'result' => ['id' => $report->id],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyAttendance(User $user, array $payload): array
    {
        $attendance = Attendance::updateOrCreate(
            [
                'company_id' => $user->company_id,
                'project_id' => $payload['project_id'],
                'employee_id' => $payload['employee_id'],
                'attendance_date' => $payload['attendance_date'],
            ],
            [
                'check_in_at' => $payload['check_in_at'] ?? now(),
                'method' => $payload['method'] ?? 'gps',
                'latitude' => $payload['latitude'] ?? null,
                'longitude' => $payload['longitude'] ?? null,
                'status' => 'present',
                'gps_verified' => isset($payload['latitude'], $payload['longitude']),
                'client_sync_id' => $payload['offline_sync_id'] ?? null,
            ]
        );

        return [
            'status' => 'applied',
            'entity_type' => Attendance::class,
            'entity_id' => $attendance->id,
            'result' => ['id' => $attendance->id],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyMaterialRequest(User $user, array $payload): array
    {
        $req = PurchaseRequisition::create([
            'company_id' => $user->company_id,
            'project_id' => $payload['project_id'],
            'cost_code_id' => $payload['cost_code_id'] ?? null,
            'requisition_number' => $payload['requisition_number'] ?? ('MR-' . Str::upper(Str::random(6))),
            'requested_by' => $user->id,
            'needed_by' => $payload['needed_by'] ?? now()->addDays(3)->toDateString(),
            'status' => 'draft',
            'notes' => $payload['notes'] ?? null,
        ]);

        return [
            'status' => 'applied',
            'entity_type' => PurchaseRequisition::class,
            'entity_id' => $req->id,
            'result' => ['id' => $req->id, 'requisition_number' => $req->requisition_number],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyMaterialIssue(User $user, array $payload): array
    {
        $movement = $this->stockService->issue([
            'warehouse_id' => $payload['warehouse_id'],
            'item_id' => $payload['item_id'],
            'project_id' => $payload['project_id'],
            'cost_code_id' => $payload['cost_code_id'],
            'wbs_item_id' => $payload['wbs_item_id'] ?? null,
            'quantity' => $payload['quantity'],
            'movement_date' => $payload['movement_date'] ?? now()->toDateString(),
            'reference' => $payload['reference'] ?? 'MOBILE-ISSUE',
        ], $user);

        return [
            'status' => 'applied',
            'entity_type' => $movement::class,
            'entity_id' => $movement->id,
            'result' => ['movement_id' => $movement->id],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applySnag(User $user, array $payload): array
    {
        $snag = SnagItem::create([
            'company_id' => $user->company_id,
            'project_id' => $payload['project_id'],
            'title' => $payload['title'],
            'location' => $payload['location'] ?? null,
            'description' => $payload['description'] ?? null,
            'deadline' => $payload['deadline'] ?? $payload['due_date'] ?? null,
            'status' => 'open',
        ]);

        return [
            'status' => 'applied',
            'entity_type' => SnagItem::class,
            'entity_id' => $snag->id,
            'result' => ['id' => $snag->id],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyIncident(User $user, array $payload): array
    {
        $incident = SafetyIncident::create([
            'company_id' => $user->company_id,
            'project_id' => $payload['project_id'],
            'reported_by' => $user->id,
            'incident_date' => $payload['incident_date'] ?? now()->toDateString(),
            'severity' => $payload['severity'] ?? 'minor',
            'description' => $payload['description'],
            'status' => 'open',
        ]);

        return [
            'status' => 'applied',
            'entity_type' => SafetyIncident::class,
            'entity_id' => $incident->id,
            'result' => ['id' => $incident->id],
        ];
    }
}
