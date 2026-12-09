<?php

use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\CompanySettingController;
use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\DummyExpenseController;
use App\Http\Controllers\Api\V1\TaxRateController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->name('api.v1.auth.login');

    Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');

        Route::get('/settings', [CompanySettingController::class, 'show'])->name('api.v1.settings.show');
        Route::put('/settings', [CompanySettingController::class, 'update'])->name('api.v1.settings.update');

        Route::apiResource('currencies', CurrencyController::class)->only(['index', 'store', 'destroy']);
        Route::apiResource('tax-rates', TaxRateController::class)->only(['index', 'store', 'destroy']);

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('api.v1.audit-logs.index');

        Route::apiResource('comments', CommentController::class)->only(['index', 'store', 'destroy']);
        Route::apiResource('attachments', AttachmentController::class)->only(['index', 'store', 'destroy']);

        Route::prefix('approvals')->group(function (): void {
            Route::get('/', [ApprovalController::class, 'index'])->name('api.v1.approvals.index');
            Route::get('/{approvalRequest}', [ApprovalController::class, 'show'])->name('api.v1.approvals.show');
            Route::post('/{approvalRequest}/approve', [ApprovalController::class, 'approve'])->name('api.v1.approvals.approve');
            Route::post('/{approvalRequest}/reject', [ApprovalController::class, 'reject'])->name('api.v1.approvals.reject');
            Route::post('/{approvalRequest}/cancel', [ApprovalController::class, 'cancel'])->name('api.v1.approvals.cancel');
        });

        Route::apiResource('dummy-expenses', DummyExpenseController::class);
        Route::post('/dummy-expenses/{dummyExpense}/submit', [DummyExpenseController::class, 'submitForApproval'])
            ->name('api.v1.dummy-expenses.submit');
    });
});
