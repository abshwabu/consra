<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ApprovalActionRequest;
use App\Http\Resources\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use App\Services\ApprovalService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ApprovalController extends Controller
{
    public function __construct(
        private readonly ApprovalService $approvalService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ApprovalRequest::class);

        $requests = ApprovalRequest::query()
            ->with(['requester', 'actions'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($requests, ApprovalRequestResource::class);
    }

    public function show(ApprovalRequest $approvalRequest): JsonResponse
    {
        Gate::authorize('view', $approvalRequest);

        return ApiResponse::success(new ApprovalRequestResource($approvalRequest->load(['requester', 'actions'])));
    }

    public function approve(ApprovalActionRequest $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        Gate::authorize('act', $approvalRequest);

        $updated = $this->approvalService->approve(
            $approvalRequest,
            $request->user(),
            $request->input('comment'),
        );

        return ApiResponse::success(new ApprovalRequestResource($updated), 'Approval step approved.');
    }

    public function reject(ApprovalActionRequest $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        Gate::authorize('act', $approvalRequest);

        $request->validate(['comment' => ['required', 'string', 'max:2000']]);

        $updated = $this->approvalService->reject(
            $approvalRequest,
            $request->user(),
            $request->string('comment'),
        );

        return ApiResponse::success(new ApprovalRequestResource($updated), 'Approval request rejected.');
    }

    public function cancel(ApprovalActionRequest $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        Gate::authorize('view', $approvalRequest);

        $updated = $this->approvalService->cancel(
            $approvalRequest,
            $request->user(),
            $request->input('comment'),
        );

        return ApiResponse::success(new ApprovalRequestResource($updated), 'Approval request cancelled.');
    }
}
