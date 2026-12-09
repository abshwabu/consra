<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CostCode;
use App\Models\Item;
use App\Models\Project;
use App\Models\Warehouse;
use App\Models\WbsItem;
use App\Services\StockService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class InventoryController extends Controller
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    public function items(): JsonResponse
    {
        Gate::authorize('viewAny', Item::class);

        return ApiResponse::success(Item::query()->with(['category', 'unitConversions'])->orderBy('sku')->get());
    }

    public function storeItem(Request $request): JsonResponse
    {
        Gate::authorize('create', Item::class);

        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:item_categories,id'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'sku' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'base_unit' => ['required', 'string', 'max:32'],
            'standard_rate' => ['sometimes', 'numeric', 'min:0'],
            'min_stock_level' => ['sometimes', 'numeric', 'min:0'],
        ]);

        return ApiResponse::success(Item::create($data), 'Item created.', 201);
    }

    public function warehouses(): JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);

        return ApiResponse::success(Warehouse::query()->with('project')->orderBy('code')->get());
    }

    public function storeWarehouse(Request $request): JsonResponse
    {
        Gate::authorize('create', Warehouse::class);

        $data = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:central,site_store'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        return ApiResponse::success(Warehouse::create($data), 'Warehouse created.', 201);
    }

    public function receive(Request $request): JsonResponse
    {
        Gate::authorize('create', Warehouse::class);

        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:32'],
        ]);

        $movement = $this->stockService->receive(
            Warehouse::query()->findOrFail($data['warehouse_id']),
            Item::query()->findOrFail($data['item_id']),
            (float) $data['quantity'],
            (float) $data['unit_cost'],
            $request->user(),
            $data['unit'] ?? null,
        );

        return ApiResponse::success($movement, 'Stock received.', 201);
    }

    public function issue(Request $request): JsonResponse
    {
        Gate::authorize('create', Warehouse::class);

        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'wbs_item_id' => ['required', 'integer', 'exists:wbs_items,id'],
            'cost_code_id' => ['required', 'integer', 'exists:cost_codes,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit' => ['nullable', 'string', 'max:32'],
            'boq_item_id' => ['nullable', 'integer', 'exists:boq_items,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $movement = $this->stockService->issueToTask(
            Warehouse::query()->findOrFail($data['warehouse_id']),
            Item::query()->findOrFail($data['item_id']),
            Project::query()->findOrFail($data['project_id']),
            WbsItem::query()->findOrFail($data['wbs_item_id']),
            CostCode::query()->findOrFail($data['cost_code_id']),
            (float) $data['quantity'],
            $request->user(),
            $data['unit'] ?? null,
            $data['boq_item_id'] ?? null,
            $data['notes'] ?? null,
        );

        return ApiResponse::success($movement, 'Material issued.', 201);
    }

    public function transfer(Request $request): JsonResponse
    {
        Gate::authorize('create', Warehouse::class);

        $data = $request->validate([
            'from_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'to_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $result = $this->stockService->transfer(
            Warehouse::query()->findOrFail($data['from_warehouse_id']),
            Warehouse::query()->findOrFail($data['to_warehouse_id']),
            Item::query()->findOrFail($data['item_id']),
            (float) $data['quantity'],
            $request->user(),
            $data['notes'] ?? null,
        );

        return ApiResponse::success($result, 'Stock transferred.', 201);
    }

    public function balance(Warehouse $warehouse, Item $item): JsonResponse
    {
        Gate::authorize('view', $warehouse);

        return ApiResponse::success($this->stockService->balance($warehouse, $item));
    }

    public function boqVariance(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success($this->stockService->boqMaterialVariance($project));
    }

    public function itemLabel(Item $item): Response
    {
        Gate::authorize('view', $item);

        $svg = $this->stockService->generateBarcodeSvg($item->barcode ?: $item->sku, $item->name);

        return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function warehouseLabel(Warehouse $warehouse): Response
    {
        Gate::authorize('view', $warehouse);

        $svg = $this->stockService->generateBarcodeSvg('LOC-' . $warehouse->code, $warehouse->name);

        return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
    }
}
