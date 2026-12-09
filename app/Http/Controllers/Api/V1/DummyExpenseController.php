<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDummyExpenseRequest;
use App\Http\Requests\Api\V1\UpdateDummyExpenseRequest;
use App\Http\Resources\ApprovalRequestResource;
use App\Http\Resources\DummyExpenseResource;
use App\Models\DummyExpense;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DummyExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DummyExpense::class);

        $expenses = DummyExpense::query()
            ->with(['requester', 'latestApprovalRequest'])
            ->latest()
            ->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($expenses, DummyExpenseResource::class);
    }

    public function store(StoreDummyExpenseRequest $request): JsonResponse
    {
        Gate::authorize('create', DummyExpense::class);

        $expense = DummyExpense::create([
            ...$request->validated(),
            'requested_by' => $request->user()->id,
            'currency' => $request->input('currency', 'ETB'),
            'approval_status' => 'draft',
        ]);

        return ApiResponse::success(new DummyExpenseResource($expense), 'Expense created.', 201);
    }

    public function show(DummyExpense $dummyExpense): JsonResponse
    {
        Gate::authorize('view', $dummyExpense);

        return ApiResponse::success(new DummyExpenseResource($dummyExpense->load(['requester', 'latestApprovalRequest.actions'])));
    }

    public function update(UpdateDummyExpenseRequest $request, DummyExpense $dummyExpense): JsonResponse
    {
        Gate::authorize('update', $dummyExpense);

        $dummyExpense->update($request->validated());

        return ApiResponse::success(new DummyExpenseResource($dummyExpense->fresh()), 'Expense updated.');
    }

    public function destroy(DummyExpense $dummyExpense): JsonResponse
    {
        Gate::authorize('delete', $dummyExpense);

        $dummyExpense->delete();

        return ApiResponse::success(message: 'Expense deleted.');
    }

    public function submitForApproval(Request $request, DummyExpense $dummyExpense): JsonResponse
    {
        Gate::authorize('update', $dummyExpense);

        $approvalRequest = $dummyExpense->submitForApproval(
            $request->user(),
            $request->input('notes'),
        );

        return ApiResponse::success(
            new ApprovalRequestResource($approvalRequest),
            'Submitted for approval.',
            201,
        );
    }
}
