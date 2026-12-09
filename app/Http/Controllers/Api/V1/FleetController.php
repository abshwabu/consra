<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\EquipmentBreakdown;
use App\Models\Project;
use App\Services\FleetService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FleetController extends Controller
{
    public function __construct(
        private readonly FleetService $fleetService,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Equipment::class);

        return ApiResponse::success(Equipment::query()->with(['category', 'maintenanceSchedules'])->orderBy('code')->get());
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Equipment::class);

        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:equipment_categories,id'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'ownership_type' => ['required', 'in:owned,rented'],
            'purchase_cost' => ['sometimes', 'numeric', 'min:0'],
            'salvage_value' => ['sometimes', 'numeric', 'min:0'],
            'useful_life_years' => ['sometimes', 'integer', 'min:1'],
            'hourly_rate' => ['sometimes', 'numeric', 'min:0'],
            'daily_rate' => ['sometimes', 'numeric', 'min:0'],
        ]);

        return ApiResponse::success(Equipment::create($data), 'Equipment created.', 201);
    }

    public function allocate(Request $request, Equipment $equipment): JsonResponse
    {
        Gate::authorize('update', $equipment);

        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'rate_type' => ['sometimes', 'in:hourly,daily'],
            'rate_amount' => ['nullable', 'numeric', 'min:0'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
        ]);

        $allocation = $this->fleetService->allocateToProject(
            $equipment,
            Project::query()->findOrFail($data['project_id']),
            $data['start_date'],
            $data['end_date'] ?? null,
            $data['rate_type'] ?? 'hourly',
            isset($data['rate_amount']) ? (float) $data['rate_amount'] : null,
            $data['cost_code_id'] ?? null,
        );

        return ApiResponse::success($allocation, 'Equipment allocated.', 201);
    }

    public function logUsage(Request $request, Equipment $equipment): JsonResponse
    {
        Gate::authorize('update', $equipment);

        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'hours_used' => ['required', 'numeric', 'gt:0'],
            'log_date' => ['required', 'date'],
            'fuel_liters' => ['sometimes', 'numeric', 'min:0'],
            'fuel_cost' => ['sometimes', 'numeric', 'min:0'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $log = $this->fleetService->logUsage(
            $equipment,
            Project::query()->findOrFail($data['project_id']),
            (float) $data['hours_used'],
            $data['log_date'],
            $request->user(),
            (float) ($data['fuel_liters'] ?? 0),
            (float) ($data['fuel_cost'] ?? 0),
            $data['cost_code_id'] ?? null,
            null,
            null,
            $data['notes'] ?? null,
        );

        return ApiResponse::success($log, 'Usage logged.', 201);
    }

    public function reportBreakdown(Request $request, Equipment $equipment): JsonResponse
    {
        Gate::authorize('update', $equipment);

        $data = $request->validate([
            'description' => ['required', 'string'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'downtime_hours' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $breakdown = $this->fleetService->reportBreakdown(
            $equipment,
            $data['description'],
            $request->user(),
            $data['project_id'] ?? null,
            (float) ($data['downtime_hours'] ?? 0),
        );

        return ApiResponse::success($breakdown, 'Breakdown reported.', 201);
    }

    public function resolveBreakdown(Request $request, EquipmentBreakdown $breakdown): JsonResponse
    {
        Gate::authorize('update', $breakdown->equipment);

        $data = $request->validate([
            'downtime_hours' => ['required', 'numeric', 'min:0'],
            'repair_cost' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $resolved = $this->fleetService->resolveBreakdown(
            $breakdown,
            (float) $data['downtime_hours'],
            (float) ($data['repair_cost'] ?? 0),
        );

        return ApiResponse::success($resolved, 'Breakdown resolved.');
    }

    public function utilization(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Equipment::class);

        return ApiResponse::success(
            $this->fleetService->utilizationReport($request->filled('project_id') ? $request->integer('project_id') : null)
        );
    }
}
