<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DevicePushToken;
use App\Models\ResumableUpload;
use App\Services\MobileSyncService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileSyncController extends Controller
{
    public function __construct(
        private readonly MobileSyncService $syncService,
    ) {}

    public function delta(Request $request): JsonResponse
    {
        $data = $this->syncService->deltaPull(
            $request->user(),
            $request->input('since'),
            $request->filled('project_id') ? $request->integer('project_id') : null
        );

        return ApiResponse::success($data);
    }

    public function push(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'actions' => ['required', 'array', 'min:1', 'max:100'],
            'actions.*.client_action_id' => ['required', 'string', 'max:80'],
            'actions.*.action_type' => ['required', 'string', 'max:64'],
            'actions.*.client_timestamp' => ['required', 'date'],
            'actions.*.conflict_strategy' => ['nullable', 'in:reject_stale,client_wins'],
            'actions.*.payload' => ['nullable', 'array'],
        ]);

        $results = $this->syncService->pushBatch($request->user(), $validated['actions']);

        return ApiResponse::success(['results' => $results]);
    }

    public function initUpload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'original_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['nullable', 'string', 'max:128'],
            'total_size' => ['required', 'integer', 'min:1'],
            'chunk_size' => ['nullable', 'integer', 'min:1024'],
            'attachable_type' => ['nullable', 'string'],
            'attachable_id' => ['nullable', 'integer'],
            'meta' => ['nullable', 'array'],
        ]);

        $upload = $this->syncService->initResumableUpload($request->user(), $validated);

        return ApiResponse::success($upload, 'Resumable upload initialized.', 201);
    }

    public function uploadChunk(Request $request, string $uploadUuid): JsonResponse
    {
        $upload = ResumableUpload::query()->where('upload_uuid', $uploadUuid)->firstOrFail();

        $validated = $request->validate([
            'chunk_index' => ['required', 'integer', 'min:0'],
            'data' => ['nullable', 'string'],
            'chunk' => ['nullable', 'file'],
        ]);

        $binary = $request->hasFile('chunk')
            ? file_get_contents($request->file('chunk')->getRealPath())
            : base64_decode((string) ($validated['data'] ?? ''), true);

        $updated = $this->syncService->appendChunk($upload, (int) $validated['chunk_index'], (string) $binary);

        return ApiResponse::success($updated);
    }

    public function completeUpload(string $uploadUuid): JsonResponse
    {
        $upload = ResumableUpload::query()->where('upload_uuid', $uploadUuid)->firstOrFail();
        $result = $this->syncService->completeUpload($upload);

        return ApiResponse::success($result, 'Upload completed.');
    }

    public function registerPushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:128'],
            'platform' => ['required', 'in:android,ios'],
            'fcm_token' => ['required', 'string', 'max:512'],
        ]);

        $token = DevicePushToken::updateOrCreate(
            ['user_id' => $request->user()->id, 'device_id' => $validated['device_id']],
            [
                'company_id' => $request->user()->company_id,
                'platform' => $validated['platform'],
                'fcm_token' => $validated['fcm_token'],
                'last_seen_at' => now(),
            ]
        );

        return ApiResponse::success($token, 'Push token registered.');
    }
}
