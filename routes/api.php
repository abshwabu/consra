<?php

use App\Http\Controllers\Api\V1\AccountingController;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BoqController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\ClientController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\CompanySettingController;
use App\Http\Controllers\Api\V1\CostCodeController;
use App\Http\Controllers\Api\V1\CrewController;
use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\DocumentManagementController;
use App\Http\Controllers\Api\V1\DummyExpenseController;
use App\Http\Controllers\Api\V1\FinanceReportController;
use App\Http\Controllers\Api\V1\FleetController;
use App\Http\Controllers\Api\V1\HrPayrollController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\MobileSyncController;
use App\Http\Controllers\Api\V1\ProcurementController;
use App\Http\Controllers\Api\V1\ReportingController;
use App\Http\Controllers\Api\V1\SiteOperationsController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ScheduleBaselineController;
use App\Http\Controllers\Api\V1\SubcontractorController;
use App\Http\Controllers\Api\V1\TaskAccountabilityController;
use App\Http\Controllers\Api\V1\TaskDependencyController;
use App\Http\Controllers\Api\V1\TaxRateController;
use App\Http\Controllers\Api\V1\WbsItemController;
use App\Http\Controllers\Api\V1\WorkCalendarController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->name('api.v1.auth.login');
    Route::get('/share-links/{token}', [DocumentManagementController::class, 'accessShareLink'])->name('api.v1.share-links.access');
    Route::get('/share-links/{token}/download', [DocumentManagementController::class, 'downloadShareLink'])->name('api.v1.share-links.download');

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

        // Module 02: Clients, Calendars, Projects, WBS, Dependencies & Baselines
        Route::apiResource('clients', ClientController::class);
        Route::apiResource('work-calendars', WorkCalendarController::class)->only(['index', 'store']);
        Route::post('/work-calendars/{workCalendar}/holidays', [WorkCalendarController::class, 'addHoliday'])
            ->name('api.v1.work-calendars.holidays.store');

        Route::apiResource('projects', ProjectController::class);
        Route::post('/projects/{project}/members', [ProjectController::class, 'syncMember'])
            ->name('api.v1.projects.members.sync');
        Route::get('/projects/{project}/gantt', [ProjectController::class, 'gantt'])
            ->name('api.v1.projects.gantt');
        Route::post('/projects/{project}/critical-path', [ProjectController::class, 'recalculateCriticalPath'])
            ->name('api.v1.projects.critical-path');
        Route::post('/projects/{project}/rollup-progress', [ProjectController::class, 'recalculateProgress'])
            ->name('api.v1.projects.rollup-progress');

        Route::prefix('projects/{project}')->group(function (): void {
            Route::get('/wbs', [WbsItemController::class, 'index'])->name('api.v1.wbs.index');
            Route::post('/wbs', [WbsItemController::class, 'store'])->name('api.v1.wbs.store');
            Route::post('/wbs/reorder', [WbsItemController::class, 'reorder'])->name('api.v1.wbs.reorder');
            Route::put('/wbs/{wbsItem}', [WbsItemController::class, 'update'])->name('api.v1.wbs.update');
            Route::post('/wbs/{wbsItem}/reschedule', [WbsItemController::class, 'reschedule'])->name('api.v1.wbs.reschedule');
            Route::delete('/wbs/{wbsItem}', [WbsItemController::class, 'destroy'])->name('api.v1.wbs.destroy');

            Route::post('/dependencies', [TaskDependencyController::class, 'store'])->name('api.v1.dependencies.store');
            Route::delete('/dependencies/{taskDependency}', [TaskDependencyController::class, 'destroy'])->name('api.v1.dependencies.destroy');

            Route::get('/baselines', [ScheduleBaselineController::class, 'index'])->name('api.v1.baselines.index');
            Route::post('/baselines', [ScheduleBaselineController::class, 'store'])->name('api.v1.baselines.store');
            Route::get('/baselines/{scheduleBaseline}/compare', [ScheduleBaselineController::class, 'compare'])->name('api.v1.baselines.compare');
        });

        // Module 03: Task Assignment, RACI, Blockers, Time Logging & Workload
        Route::apiResource('subcontractors', SubcontractorController::class)->only(['index', 'store', 'destroy']);
        Route::apiResource('crews', CrewController::class)->only(['index', 'store', 'destroy']);
        Route::get('/my-tasks', [TaskAccountabilityController::class, 'myTasks'])->name('api.v1.my-tasks');
        Route::get('/workload', [TaskAccountabilityController::class, 'workload'])->name('api.v1.workload');
        Route::get('/wbs/{wbsItem}/accountability', [TaskAccountabilityController::class, 'accountability'])->name('api.v1.wbs.accountability');
        Route::post('/wbs/{wbsItem}/assign', [TaskAccountabilityController::class, 'assign'])->name('api.v1.wbs.assign');
        Route::post('/wbs/{wbsItem}/reassign', [TaskAccountabilityController::class, 'reassign'])->name('api.v1.wbs.reassign');
        Route::post('/wbs/{wbsItem}/approve', [TaskAccountabilityController::class, 'approve'])->name('api.v1.wbs.approve');
        Route::post('/wbs/{wbsItem}/blockers', [TaskAccountabilityController::class, 'reportBlocker'])->name('api.v1.wbs.blockers.store');
        Route::post('/task-blockers/{blocker}/resolve', [TaskAccountabilityController::class, 'resolveBlocker'])->name('api.v1.blockers.resolve');
        Route::post('/wbs/{wbsItem}/time-logs', [TaskAccountabilityController::class, 'logTime'])->name('api.v1.wbs.time-logs.store');

        // Module 04: Cost Codes, BOQ, Project Budgets, Commitments, Actuals & Variance
        Route::apiResource('cost-codes', CostCodeController::class)->only(['index', 'store', 'destroy']);
        Route::prefix('projects/{project}')->group(function (): void {
            Route::get('/boq', [BoqController::class, 'index'])->name('api.v1.boq.index');
            Route::post('/boq', [BoqController::class, 'store'])->name('api.v1.boq.store');
            Route::get('/boq/export', [BoqController::class, 'export'])->name('api.v1.boq.export');
            Route::post('/boq/import', [BoqController::class, 'import'])->name('api.v1.boq.import');
            Route::delete('/boq/{boqItem}', [BoqController::class, 'destroy'])->name('api.v1.boq.destroy');

            Route::get('/budgets', [BudgetController::class, 'index'])->name('api.v1.budgets.index');
            Route::post('/budgets/from-boq', [BudgetController::class, 'createFromBoq'])->name('api.v1.budgets.from-boq');
            Route::post('/budgets/{projectBudget}/approve', [BudgetController::class, 'approve'])->name('api.v1.budgets.approve');
            Route::get('/variance', [BudgetController::class, 'variance'])->name('api.v1.budgets.variance');

            Route::post('/commitments', [BudgetController::class, 'postCommitment'])->name('api.v1.commitments.store');
            Route::post('/actuals', [BudgetController::class, 'postActual'])->name('api.v1.actuals.store');
            Route::post('/budget-changes', [BudgetController::class, 'storeChangeRequest'])->name('api.v1.budget-changes.store');
        });
        Route::post('/budget-changes/{budgetChangeRequest}/submit', [BudgetController::class, 'submitChangeRequest'])
            ->name('api.v1.budget-changes.submit');

        // Module 05: Finance, GL, AP, AR, Progress Billing & Reports
        Route::prefix('finance')->group(function (): void {
            Route::get('/accounts', [AccountingController::class, 'accounts']);
            Route::post('/fiscal-periods/{fiscalPeriod}/close', [AccountingController::class, 'closePeriod']);
            Route::post('/journals', [AccountingController::class, 'postJournal']);
            Route::post('/vendor-bills', [AccountingController::class, 'storeVendorBill']);
            Route::post('/vendor-bills/{vendorBill}/pay', [AccountingController::class, 'payVendorBill']);
            Route::post('/projects/{project}/ipc', [AccountingController::class, 'storeIpc']);

            Route::get('/reports/trial-balance', [FinanceReportController::class, 'trialBalance']);
            Route::get('/reports/trial-balance/export', [FinanceReportController::class, 'exportTrialBalance']);
            Route::get('/reports/pnl', [FinanceReportController::class, 'profitAndLoss']);
            Route::get('/reports/balance-sheet', [FinanceReportController::class, 'balanceSheet']);
            Route::get('/reports/aging', [FinanceReportController::class, 'aging']);
            Route::get('/reports/wip', [FinanceReportController::class, 'wip']);
            Route::get('/projects/{project}/cash-flow', [FinanceReportController::class, 'projectCashFlow']);
        });

        // Module 06: Procurement & Subcontractor Management
        Route::prefix('procurement')->group(function (): void {
            Route::get('/vendors', [ProcurementController::class, 'vendors']);
            Route::post('/vendors', [ProcurementController::class, 'storeVendor']);
            Route::post('/vendors/{vendor}/evaluate', [ProcurementController::class, 'evaluateVendor']);
            Route::post('/requisitions', [ProcurementController::class, 'storeRequisition']);
            Route::get('/rfqs/{rfq}/compare', [ProcurementController::class, 'compareRfq']);
            Route::post('/quotations/{quotation}/po', [ProcurementController::class, 'createPoFromQuotation']);
            Route::post('/purchase-orders/{purchaseOrder}/submit', [ProcurementController::class, 'submitPo']);
            Route::post('/purchase-orders/{purchaseOrder}/receive', [ProcurementController::class, 'receiveGoods']);
            Route::get('/purchase-orders/{purchaseOrder}/match/{vendorBill}', [ProcurementController::class, 'threeWayMatch']);
            Route::post('/projects/{project}/subcontracts', [ProcurementController::class, 'storeSubcontract']);
            Route::post('/subcontracts/{subcontract}/certify', [ProcurementController::class, 'certifySubcontract']);
        });

        // Module 07: Inventory & Site Materials
        Route::prefix('inventory')->group(function (): void {
            Route::get('/items', [InventoryController::class, 'items']);
            Route::post('/items', [InventoryController::class, 'storeItem']);
            Route::get('/items/{item}/label', [InventoryController::class, 'itemLabel']);
            Route::get('/warehouses', [InventoryController::class, 'warehouses']);
            Route::post('/warehouses', [InventoryController::class, 'storeWarehouse']);
            Route::get('/warehouses/{warehouse}/label', [InventoryController::class, 'warehouseLabel']);
            Route::post('/receive', [InventoryController::class, 'receive']);
            Route::post('/issue', [InventoryController::class, 'issue']);
            Route::post('/transfer', [InventoryController::class, 'transfer']);
            Route::get('/warehouses/{warehouse}/items/{item}/balance', [InventoryController::class, 'balance']);
            Route::get('/projects/{project}/boq-variance', [InventoryController::class, 'boqVariance']);
        });

        // Module 08: Equipment & Fleet
        Route::prefix('fleet')->group(function (): void {
            Route::get('/equipment', [FleetController::class, 'index']);
            Route::post('/equipment', [FleetController::class, 'store']);
            Route::post('/equipment/{equipment}/allocate', [FleetController::class, 'allocate']);
            Route::post('/equipment/{equipment}/usage', [FleetController::class, 'logUsage']);
            Route::post('/equipment/{equipment}/breakdowns', [FleetController::class, 'reportBreakdown']);
            Route::post('/breakdowns/{breakdown}/resolve', [FleetController::class, 'resolveBreakdown']);
            Route::get('/utilization', [FleetController::class, 'utilization']);
        });

        // Module 09: HR, Labor & Payroll
        Route::prefix('hr')->group(function (): void {
            Route::get('/employees', [HrPayrollController::class, 'employees']);
            Route::post('/employees', [HrPayrollController::class, 'storeEmployee']);
            Route::post('/attendance/sync', [HrPayrollController::class, 'syncAttendance']);
            Route::post('/timesheets', [HrPayrollController::class, 'storeTimesheet']);
            Route::post('/payroll-runs', [HrPayrollController::class, 'runPayroll']);
            Route::post('/payroll-runs/{payrollRun}/post', [HrPayrollController::class, 'postPayroll']);
            Route::get('/payslips/{payslip}/pdf', [HrPayrollController::class, 'payslipPdf']);
            Route::post('/leaves', [HrPayrollController::class, 'storeLeave']);
        });

        // Module 10: Site Operations, Quality, Safety, RFIs, Change Orders & Meetings
        Route::prefix('site-ops')->group(function (): void {
            Route::post('/projects/{project}/daily-reports', [SiteOperationsController::class, 'storeDailyReport']);
            Route::get('/daily-reports/{dailySiteReport}/pdf', [SiteOperationsController::class, 'dailyReportPdf']);
            Route::post('/projects/{project}/inspections', [SiteOperationsController::class, 'storeInspection']);
            Route::post('/projects/{project}/ncrs', [SiteOperationsController::class, 'storeNcr']);
            Route::post('/projects/{project}/snags', [SiteOperationsController::class, 'storeSnag']);
            Route::post('/projects/{project}/incidents', [SiteOperationsController::class, 'storeIncident']);
            Route::post('/projects/{project}/permits', [SiteOperationsController::class, 'storePermit']);
            Route::post('/projects/{project}/rfis', [SiteOperationsController::class, 'storeRfi']);
            Route::post('/rfis/{rfi}/answer', [SiteOperationsController::class, 'answerRfi']);
            Route::post('/projects/{project}/submittals', [SiteOperationsController::class, 'storeSubmittal']);
            Route::post('/projects/{project}/change-orders', [SiteOperationsController::class, 'storeChangeOrder']);
            Route::post('/change-orders/{changeOrder}/submit', [SiteOperationsController::class, 'submitChangeOrder']);
            Route::get('/change-orders/{changeOrder}/pdf', [SiteOperationsController::class, 'changeOrderPdf']);
            Route::post('/projects/{project}/meetings', [SiteOperationsController::class, 'storeMeeting']);
            Route::post('/meeting-actions/{actionItem}/convert-to-task', [SiteOperationsController::class, 'convertActionToTask']);
        });

        // Module 11: Document & Drawing Management
        Route::prefix('dms')->group(function (): void {
            Route::get('/search', [DocumentManagementController::class, 'search']);
            Route::post('/folders', [DocumentManagementController::class, 'storeFolder']);
            Route::post('/folders/{folder}/permissions', [DocumentManagementController::class, 'setFolderPermission']);

            Route::get('/documents', [DocumentManagementController::class, 'indexDocuments']);
            Route::post('/documents', [DocumentManagementController::class, 'storeDocument']);
            Route::post('/documents/{document}/check-out', [DocumentManagementController::class, 'checkOut']);
            Route::post('/documents/{document}/check-in', [DocumentManagementController::class, 'checkIn']);
            Route::get('/document-versions/{version}/download', [DocumentManagementController::class, 'downloadDocumentVersion']);
            Route::get('/document-versions/{version}/preview', [DocumentManagementController::class, 'previewDocumentVersion']);

            Route::get('/drawings', [DocumentManagementController::class, 'indexDrawings']);
            Route::post('/projects/{project}/drawings', [DocumentManagementController::class, 'storeDrawing']);
            Route::post('/drawings/{drawing}/revisions', [DocumentManagementController::class, 'addDrawingRevision']);
            Route::get('/drawing-revisions/{revision}/download', [DocumentManagementController::class, 'downloadDrawingRevision']);
            Route::get('/drawing-revisions/{revision}/preview', [DocumentManagementController::class, 'previewDrawingRevision']);

            Route::post('/projects/{project}/transmittals', [DocumentManagementController::class, 'storeTransmittal']);
            Route::post('/projects/{project}/contracts', [DocumentManagementController::class, 'storeContractDocument']);
            Route::post('/contracts/expiry-reminders', [DocumentManagementController::class, 'runExpiryReminders']);

            Route::post('/share-links', [DocumentManagementController::class, 'createShareLink']);
        });

        // Module 12: Dashboards, Earned Value, Risk Register, Report Builder & Client Portal
        Route::prefix('reports')->group(function (): void {
            Route::get('/executive', [ReportingController::class, 'executive']);
            Route::get('/accountability', [ReportingController::class, 'accountability']);
            Route::get('/projects/{project}/health', [ReportingController::class, 'projectHealth']);
            Route::get('/projects/{project}/evm', [ReportingController::class, 'earnedValue']);
            Route::get('/projects/{project}/risks', [ReportingController::class, 'indexRisks']);
            Route::post('/projects/{project}/risks', [ReportingController::class, 'storeRisk']);
            Route::post('/saved', [ReportingController::class, 'storeSavedReport']);
            Route::get('/saved/{savedReport}/export', [ReportingController::class, 'exportSavedReport']);
            Route::post('/run-scheduled', [ReportingController::class, 'runScheduledReports']);
        });

        Route::get('/client-portal/projects/{project}', [ReportingController::class, 'clientPortal']);

        // Module 13: Mobile Offline-First Delta Sync, Resumable Uploads & Push Tokens
        Route::prefix('mobile')->group(function (): void {
            Route::get('/sync/delta', [MobileSyncController::class, 'delta']);
            Route::post('/sync/push', [MobileSyncController::class, 'push']);
            Route::post('/uploads/init', [MobileSyncController::class, 'initUpload']);
            Route::post('/uploads/{uploadUuid}/chunk', [MobileSyncController::class, 'uploadChunk']);
            Route::post('/uploads/{uploadUuid}/complete', [MobileSyncController::class, 'completeUpload']);
            Route::post('/push-tokens', [MobileSyncController::class, 'registerPushToken']);
        });
    });
});
