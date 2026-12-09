<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\Rfq;
use App\Models\Subcontract;
use App\Models\Subcontractor;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Models\VendorQuotation;
use App\Services\ProcurementService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProcurementController extends Controller
{
    public function __construct(
        private readonly ProcurementService $procurement,
    ) {}

    public function vendors(): JsonResponse
    {
        Gate::authorize('viewAny', Vendor::class);

        return ApiResponse::success(Vendor::query()->orderBy('name')->get());
    }

    public function storeVendor(Request $request): JsonResponse
    {
        Gate::authorize('create', Vendor::class);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:64'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email'],
            'license_number' => ['nullable', 'string', 'max:64'],
            'license_expiry' => ['nullable', 'date'],
        ]);

        return ApiResponse::success(Vendor::create($data), 'Vendor created.', 201);
    }

    public function evaluateVendor(Request $request, Vendor $vendor): JsonResponse
    {
        Gate::authorize('update', $vendor);

        $data = $request->validate([
            'delivery_score' => ['required', 'integer', 'between:1,5'],
            'quality_score' => ['required', 'integer', 'between:1,5'],
            'price_score' => ['required', 'integer', 'between:1,5'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $perf = $this->procurement->evaluateVendor(
            $vendor,
            $request->user(),
            $data['delivery_score'],
            $data['quality_score'],
            $data['price_score'],
            $data['project_id'] ?? null,
            $data['notes'] ?? null,
        );

        return ApiResponse::success($perf, 'Vendor performance recorded.', 201);
    }

    public function storeRequisition(Request $request): JsonResponse
    {
        Gate::authorize('create', PurchaseRequisition::class);

        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'cost_code_id' => ['required', 'integer', 'exists:cost_codes,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'pr_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string'],
            'items.*.unit' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.estimated_unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $total = collect($data['items'])->sum(fn ($i) => $i['quantity'] * $i['estimated_unit_price']);

        $pr = PurchaseRequisition::create([
            ...$data,
            'requested_by' => $request->user()->id,
            'estimated_total' => round($total, 2),
        ]);

        foreach ($data['items'] as $item) {
            $pr->items()->create([
                ...$item,
                'estimated_total' => round($item['quantity'] * $item['estimated_unit_price'], 2),
            ]);
        }

        return ApiResponse::success($pr->load('items'), 'Purchase requisition created.', 201);
    }

    public function compareRfq(Rfq $rfq): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        return ApiResponse::success($this->procurement->compareQuotations($rfq));
    }

    public function createPoFromQuotation(Request $request, VendorQuotation $quotation): JsonResponse
    {
        Gate::authorize('create', PurchaseOrder::class);

        $data = $request->validate([
            'cost_code_id' => ['required', 'integer', 'exists:cost_codes,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
        ]);

        $po = $this->procurement->createPoFromQuotation($quotation, $data['cost_code_id'], $data['wbs_item_id'] ?? null);

        return ApiResponse::success($po, 'Purchase order created.', 201);
    }

    public function submitPo(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize('update', $purchaseOrder);

        $approvalRequest = $this->procurement->submitPoForApproval($purchaseOrder, $request->user());

        return ApiResponse::success($approvalRequest, 'PO submitted for approval.', 201);
    }

    public function receiveGoods(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        Gate::authorize('update', $purchaseOrder);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer'],
            'items.*.quantity_received' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $grn = $this->procurement->receiveGoods($purchaseOrder, $data['items'], $request->user(), $data['notes'] ?? null);

        return ApiResponse::success($grn, 'Goods received.', 201);
    }

    public function threeWayMatch(PurchaseOrder $purchaseOrder, VendorBill $vendorBill): JsonResponse
    {
        Gate::authorize('view', $purchaseOrder);

        return ApiResponse::success($this->procurement->threeWayMatch($purchaseOrder, $vendorBill));
    }

    public function storeSubcontract(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', Subcontract::class);

        $data = $request->validate([
            'subcontractor_id' => ['required', 'integer', 'exists:subcontractors,id'],
            'cost_code_id' => ['required', 'integer', 'exists:cost_codes,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'contract_number' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'scope' => ['nullable', 'string'],
            'contract_value' => ['required', 'numeric', 'gt:0'],
            'retention_percent' => ['sometimes', 'numeric', 'min:0', 'max:50'],
        ]);

        $subcontractor = Subcontractor::query()->findOrFail($data['subcontractor_id']);
        $subcontract = $this->procurement->createSubcontract($project, $subcontractor, $data);

        return ApiResponse::success($subcontract, 'Subcontract created.', 201);
    }

    public function certifySubcontract(Request $request, Subcontract $subcontract): JsonResponse
    {
        Gate::authorize('create', Subcontract::class);

        $data = $request->validate([
            'measured_percent' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);

        $cert = $this->procurement->certifySubcontract($subcontract, (float) $data['measured_percent'], $request->user());

        return ApiResponse::success($cert, 'Subcontractor certificate issued.', 201);
    }
}
