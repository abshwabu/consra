<?php

use App\Http\Resources\ProjectResource;
use App\Http\Resources\TaskDependencyResource;
use App\Http\Resources\WbsItemResource;
use App\Models\ChangeOrder;
use App\Models\ContractDocument;
use App\Models\DailySiteReport;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\Drawing;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\Rfi;
use App\Models\SnagItem;
use App\Models\PurchaseOrder;
use App\Models\StockAlert;
use App\Models\Subcontract;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WarehouseStock;
use App\Models\WbsItem;
use App\Services\BudgetService;
use App\Services\FleetService;
use App\Services\ReportingService;
use App\Services\WorkloadService;
use App\Support\Date\EthiopianDate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Dashboard', [
        'appName' => config('app.name', 'Consra ERP'),
        'dates' => EthiopianDate::dualDisplay(now()),
    ]);
});

Route::middleware(['auth', 'tenant'])->group(function (): void {
    Route::get('/projects/{project}/gantt', function (Project $project) {
        $items = $project->wbsItems()->orderBy('sort_order')->get();
        $dependencies = $project->dependencies()->get();
        $baseline = $project->baselines()->where('is_active', true)->with('items')->first();

        return Inertia::render('Projects/Gantt', [
            'project' => (new ProjectResource($project))->resolve(),
            'items' => WbsItemResource::collection($items)->resolve(),
            'dependencies' => TaskDependencyResource::collection($dependencies)->resolve(),
            'baselineItems' => $baseline?->items->keyBy('wbs_item_id') ?? (object) [],
        ]);
    })->name('projects.gantt');

    Route::get('/my-tasks', function (WorkloadService $workloadService) {
        $tasks = WbsItem::query()
            ->whereIn('node_type', [WbsItem::TYPE_TASK, WbsItem::TYPE_MILESTONE])
            ->orderByRaw('COALESCE(due_date, planned_end_date) ASC')
            ->get(['id', 'project_id', 'code', 'title', 'status', 'priority', 'assigned_to', 'progress_percent', 'due_date', 'planned_end_date']);

        return Inertia::render('Tasks/MyTasks', [
            'tasks' => $tasks,
            'projects' => Project::query()->get(['id', 'code', 'name']),
            'users' => User::query()->where('is_active', true)->get(['id', 'name']),
            'workload' => $workloadService->summary(),
        ]);
    })->name('tasks.my-tasks');

    Route::get('/projects/{project}/budget-variance', function (Project $project, BudgetService $budgetService) {
        return Inertia::render('Projects/BudgetVariance', [
            'project' => (new ProjectResource($project))->resolve(),
            'report' => $budgetService->varianceReport($project),
        ]);
    })->name('projects.budget-variance');

    Route::get('/procurement', function () {
        return Inertia::render('Procurement/Index', [
            'purchaseOrders' => PurchaseOrder::query()->with('vendor')->latest()->get(),
            'subcontracts' => Subcontract::query()->with('subcontractor')->latest()->get(),
            'vendors' => Vendor::query()->orderBy('name')->get(),
        ]);
    })->name('procurement.index');

    Route::get('/inventory', function () {
        return Inertia::render('Inventory/Index', [
            'stocks' => WarehouseStock::query()->with(['warehouse', 'item'])->get(),
            'alerts' => StockAlert::query()->latest('triggered_at')->limit(10)->get(),
        ]);
    })->name('inventory.index');

    Route::get('/fleet', function (FleetService $fleetService) {
        return Inertia::render('Fleet/Index', [
            'utilization' => $fleetService->utilizationReport(),
        ]);
    })->name('fleet.index');

    Route::get('/hr', function () {
        return Inertia::render('Hr/Index', [
            'employees' => Employee::query()->orderBy('employee_number')->get(),
            'payrollRuns' => PayrollRun::query()->latest()->get(),
        ]);
    })->name('hr.index');

    Route::get('/site-ops', function () {
        return Inertia::render('SiteOps/Index', [
            'dailyReports' => DailySiteReport::query()->with('project')->latest('report_date')->limit(15)->get(),
            'changeOrders' => ChangeOrder::query()->latest()->limit(15)->get(),
            'snags' => SnagItem::query()->latest()->limit(15)->get(),
            'rfis' => Rfi::query()->latest()->limit(15)->get(),
        ]);
    })->name('site-ops.index');

    Route::get('/documents', function () {
        return Inertia::render('Documents/Index', [
            'documents' => Document::query()->with('currentVersion')->latest()->limit(25)->get(),
            'drawings' => Drawing::query()->with('currentRevision')->latest()->limit(25)->get(),
            'contractDocuments' => ContractDocument::query()->orderBy('expiry_date')->limit(25)->get(),
            'folders' => DocumentFolder::query()->orderBy('name')->get(),
        ]);
    })->name('documents.index');

    Route::get('/dashboards/executive', function (ReportingService $reportingService) {
        $firstProject = Project::query()->first();

        return Inertia::render('Dashboards/Executive', [
            'executive' => $reportingService->executiveDashboard(),
            'health' => $firstProject ? $reportingService->projectHealth($firstProject) : null,
            'accountability' => $reportingService->accountabilityReport()->all(),
        ]);
    })->name('dashboards.executive');

    Route::get('/client-portal/projects/{project}', function (Project $project, ReportingService $reportingService) {
        return Inertia::render('ClientPortal/Show', [
            'portal' => $reportingService->clientPortal($project),
        ]);
    })->name('client-portal.show');
});
