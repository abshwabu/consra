<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\ApprovalWorkflow;
use App\Models\BudgetLine;
use App\Models\CostCommitment;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptNote;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Rfq;
use App\Models\StockMovement;
use App\Models\Subcontract;
use App\Models\Subcontractor;
use App\Models\SubcontractorCertificate;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Models\VendorPerformance;
use App\Models\VendorQuotation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProcurementService
{
    public function __construct(
        private readonly BudgetService $budgetService,
        private readonly PostingService $postingService,
    ) {}

    public function evaluateVendor(
        Vendor|Subcontractor $vendor,
        User $evaluator,
        int $deliveryScore,
        int $qualityScore,
        int $priceScore,
        ?int $projectId = null,
        ?string $notes = null,
    ): VendorPerformance {
        $overall = round(($deliveryScore + $qualityScore + $priceScore) / 3, 2);

        $perf = VendorPerformance::create([
            'company_id' => $vendor->company_id,
            'vendor_type' => $vendor->getMorphClass(),
            'vendor_id' => $vendor->getKey(),
            'project_id' => $projectId,
            'delivery_score' => $deliveryScore,
            'quality_score' => $qualityScore,
            'price_score' => $priceScore,
            'overall_score' => $overall,
            'notes' => $notes,
            'evaluated_by' => $evaluator->id,
            'evaluated_at' => now(),
        ]);

        $avg = (float) VendorPerformance::query()
            ->where('vendor_type', $vendor->getMorphClass())
            ->where('vendor_id', $vendor->getKey())
            ->avg('overall_score');

        $vendor->update(['rating' => round($avg, 2)]);

        return $perf;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function compareQuotations(Rfq $rfq): array
    {
        $quotations = $rfq->quotations()->with('vendor')->orderBy('quoted_total')->get();
        $lowestPrice = $quotations->min('quoted_total');

        return $quotations->map(fn (VendorQuotation $q) => [
            'id' => $q->id,
            'quotation_number' => $q->quotation_number,
            'vendor_id' => $q->vendor_id,
            'vendor_name' => $q->vendor?->name,
            'vendor_rating' => (float) ($q->vendor?->rating ?? 0),
            'quoted_total' => (float) $q->quoted_total,
            'delivery_days' => $q->delivery_days,
            'is_lowest_price' => (float) $q->quoted_total === (float) $lowestPrice,
            'is_selected' => $q->is_selected,
        ])->values()->all();
    }

    public function createPoFromQuotation(
        VendorQuotation $quotation,
        int $costCodeId,
        ?int $wbsItemId = null,
        ?string $poNumber = null,
    ): PurchaseOrder {
        $quotation->loadMissing(['rfq', 'items']);

        return DB::transaction(function () use ($quotation, $costCodeId, $wbsItemId, $poNumber): PurchaseOrder {
            $quotation->update(['is_selected' => true]);
            $quotation->rfq->update(['status' => 'awarded']);

            $po = PurchaseOrder::create([
                'company_id' => $quotation->company_id,
                'project_id' => $quotation->rfq->project_id,
                'cost_code_id' => $costCodeId,
                'wbs_item_id' => $wbsItemId,
                'vendor_id' => $quotation->vendor_id,
                'purchase_requisition_id' => $quotation->rfq->purchase_requisition_id,
                'vendor_quotation_id' => $quotation->id,
                'po_number' => $poNumber ?? ('PO-' . strtoupper(uniqid())),
                'order_date' => now()->toDateString(),
                'expected_delivery_date' => now()->addDays($quotation->delivery_days)->toDateString(),
                'total_amount' => $quotation->quoted_total,
                'currency' => 'ETB',
                'approval_status' => 'draft',
                'status' => 'draft',
            ]);

            foreach ($quotation->items as $item) {
                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'description' => $item->description,
                    'unit' => $item->unit,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'total_price' => $item->total_price,
                ]);
            }

            $this->checkPoBudget($po);

            return $po->fresh('items');
        });
    }

    /**
     * Check remaining budget for a PO and flag overruns requiring elevated approval.
     *
     * @return array{remaining_budget: float, exceeds_budget: bool, overrun_amount: float}
     */
    public function checkPoBudget(PurchaseOrder $po): array
    {
        $currentBudget = ProjectBudget::query()
            ->where('project_id', $po->project_id)
            ->where('is_current', true)
            ->first();

        $remaining = 0.0;

        if ($currentBudget) {
            $line = BudgetLine::query()
                ->where('project_budget_id', $currentBudget->id)
                ->when($po->wbs_item_id !== null, fn ($q) => $q->where('wbs_item_id', $po->wbs_item_id))
                ->where('cost_code_id', $po->cost_code_id)
                ->first();

            if ($line) {
                $used = max((float) $line->committed_amount, (float) $line->actual_amount);
                $remaining = round(max(0.0, (float) $line->budget_amount - $used), 2);
            }
        }

        $exceeds = (float) $po->total_amount > $remaining;
        $overrun = $exceeds ? round((float) $po->total_amount - $remaining, 2) : 0.0;

        $po->update([
            'exceeds_budget' => $exceeds,
            'budget_overrun_amount' => $overrun,
        ]);

        return [
            'remaining_budget' => $remaining,
            'exceeds_budget' => $exceeds,
            'overrun_amount' => $overrun,
        ];
    }

    public function submitPoForApproval(PurchaseOrder $po, User $requester): ApprovalRequest
    {
        $budgetCheck = $this->checkPoBudget($po);

        if ($budgetCheck['exceeds_budget']) {
            $hasElevated = ApprovalWorkflow::query()
                ->where('company_id', $po->company_id)
                ->where('approvable_type', PurchaseOrder::class)
                ->where('code', 'PO_ELEVATED')
                ->where('is_active', true)
                ->exists();

            if (! $hasElevated) {
                throw new InvalidArgumentException(
                    "PO {$po->po_number} exceeds remaining budget by {$budgetCheck['overrun_amount']} and requires an elevated approval workflow (PO_ELEVATED)."
                );
            }

            return $po->submitForApproval($requester, 'Exceeds budget — elevated approval required', 'PO_ELEVATED');
        }

        return $po->submitForApproval($requester, 'Within budget');
    }

    /**
     * Receive goods against a PO, updating received quantities, stock movements, and ensuring commitment is posted.
     *
     * @param  list<array{purchase_order_item_id: int, quantity_received: float}>  $items
     */
    public function receiveGoods(PurchaseOrder $po, array $items, User $receiver, ?string $notes = null): GoodsReceiptNote
    {
        return DB::transaction(function () use ($po, $items, $receiver, $notes): GoodsReceiptNote {
            $grn = GoodsReceiptNote::create([
                'company_id' => $po->company_id,
                'project_id' => $po->project_id,
                'purchase_order_id' => $po->id,
                'grn_number' => 'GRN-' . strtoupper(uniqid()),
                'received_by' => $receiver->id,
                'received_date' => now()->toDateString(),
                'notes' => $notes,
                'status' => 'received',
            ]);

            foreach ($items as $row) {
                /** @var PurchaseOrderItem $poItem */
                $poItem = PurchaseOrderItem::query()
                    ->where('purchase_order_id', $po->id)
                    ->findOrFail($row['purchase_order_item_id']);

                $qty = (float) $row['quantity_received'];
                if ($qty <= 0) {
                    continue;
                }

                GoodsReceiptItem::create([
                    'goods_receipt_note_id' => $grn->id,
                    'purchase_order_item_id' => $poItem->id,
                    'description' => $poItem->description,
                    'unit' => $poItem->unit,
                    'quantity_received' => $qty,
                    'unit_cost' => $poItem->unit_price,
                ]);

                $poItem->increment('received_quantity', $qty);

                StockMovement::create([
                    'company_id' => $po->company_id,
                    'project_id' => $po->project_id,
                    'grn_id' => $grn->id,
                    'item_code' => $poItem->item_code,
                    'description' => $poItem->description,
                    'unit' => $poItem->unit,
                    'quantity' => $qty,
                    'unit_cost' => $poItem->unit_price,
                    'movement_type' => 'receipt',
                    'moved_at' => now(),
                ]);
            }

            $po->refresh();
            $allReceived = $po->items()->get()->every(
                fn (PurchaseOrderItem $i) => (float) $i->received_quantity >= (float) $i->quantity
            );

            $po->update(['status' => $allReceived ? 'received' : 'partially_received']);

            // Ensure PO commitment is posted to budget
            $commitmentExists = CostCommitment::query()
                ->where('project_id', $po->project_id)
                ->where('reference_number', $po->po_number)
                ->exists();

            if (! $commitmentExists) {
                $this->budgetService->postCommitment($po->project, [
                    'wbs_item_id' => $po->wbs_item_id,
                    'cost_code_id' => $po->cost_code_id,
                    'type' => 'po',
                    'reference_number' => $po->po_number,
                    'vendor_name' => $po->vendor?->name,
                    'description' => "PO {$po->po_number} (GRN {$grn->grn_number})",
                    'amount' => (float) $po->total_amount,
                    'currency' => $po->currency,
                ]);
            }

            return $grn->load('items');
        });
    }

    /**
     * 3-Way Match: PO vs GRN received value vs Vendor Bill subtotal.
     *
     * @return array{matched: bool, po_amount: float, grn_amount: float, bill_amount: float, discrepancies: list<string>}
     */
    public function threeWayMatch(PurchaseOrder $po, VendorBill $bill): array
    {
        $poAmount = round((float) $po->total_amount, 2);

        $grnAmount = round((float) GoodsReceiptItem::query()
            ->whereHas('grn', fn ($q) => $q->where('purchase_order_id', $po->id))
            ->selectRaw('SUM(quantity_received * unit_cost) as total')
            ->value('total'), 2);

        $billAmount = round((float) $bill->subtotal, 2);

        $discrepancies = [];
        if (abs($poAmount - $billAmount) >= 0.01) {
            $discrepancies[] = "Bill subtotal ({$billAmount}) does not match PO total ({$poAmount}).";
        }
        if (abs($grnAmount - $billAmount) >= 0.01) {
            $discrepancies[] = "Bill subtotal ({$billAmount}) does not match GRN received value ({$grnAmount}).";
        }

        return [
            'matched' => empty($discrepancies),
            'po_amount' => $poAmount,
            'grn_amount' => $grnAmount,
            'bill_amount' => $billAmount,
            'discrepancies' => $discrepancies,
        ];
    }

    public function createSubcontract(Project $project, Subcontractor $subcontractor, array $data): Subcontract
    {
        return DB::transaction(function () use ($project, $subcontractor, $data): Subcontract {
            $subcontract = Subcontract::create([
                ...$data,
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'subcontractor_id' => $subcontractor->id,
                'status' => $data['status'] ?? 'active',
            ]);

            $this->budgetService->postCommitment($project, [
                'wbs_item_id' => $subcontract->wbs_item_id,
                'cost_code_id' => $subcontract->cost_code_id,
                'type' => 'subcontract',
                'reference_number' => $subcontract->contract_number,
                'vendor_name' => $subcontractor->name,
                'description' => "Subcontract: {$subcontract->title}",
                'amount' => (float) $subcontract->contract_value,
            ]);

            return $subcontract;
        });
    }

    public function certifySubcontract(
        Subcontract $subcontract,
        float $measuredPercent,
        User $actor,
        ?string $certificateNumber = null,
    ): SubcontractorCertificate {
        return DB::transaction(function () use ($subcontract, $measuredPercent, $actor, $certificateNumber): SubcontractorCertificate {
            $revisedValue = $subcontract->revisedContractValue();
            $cumulativeGross = round($revisedValue * ($measuredPercent / 100), 2);
            $previousCertified = (float) $subcontract->certificates()
                ->whereIn('status', ['approved', 'paid'])
                ->sum('gross_amount');

            $thisCertGross = round(max(0.0, $cumulativeGross - $previousCertified), 2);
            $retention = round($thisCertGross * ((float) $subcontract->retention_percent / 100), 2);
            $netPayable = round($thisCertGross - $retention, 2);

            $cert = SubcontractorCertificate::create([
                'company_id' => $subcontract->company_id,
                'subcontract_id' => $subcontract->id,
                'project_id' => $subcontract->project_id,
                'certificate_number' => $certificateNumber ?? ('SCERT-' . strtoupper(uniqid())),
                'certificate_date' => now()->toDateString(),
                'measured_percent' => $measuredPercent,
                'gross_amount' => $thisCertGross,
                'retention_amount' => $retention,
                'previous_certified_amount' => $previousCertified,
                'net_payable' => $netPayable,
                'status' => 'approved',
            ]);

            $bill = VendorBill::create([
                'company_id' => $subcontract->company_id,
                'project_id' => $subcontract->project_id,
                'cost_code_id' => $subcontract->cost_code_id,
                'subcontractor_id' => $subcontract->subcontractor_id,
                'vendor_name' => $subcontract->subcontractor->name,
                'bill_number' => 'BILL-' . $cert->certificate_number,
                'bill_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
                'subtotal' => $netPayable,
                'currency' => 'ETB',
                'exchange_rate' => 1.0,
                'vat_rate' => 15.00,
                'withholding_rate' => 2.00,
            ]);

            $this->postingService->postVendorBill($bill, $actor);
            $cert->update(['vendor_bill_id' => $bill->id]);

            return $cert->fresh('vendorBill');
        });
    }
}
