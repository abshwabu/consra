<?php

use App\Models\ApprovalWorkflow;
use App\Models\BoqItem;
use App\Models\CostCode;
use App\Models\CostCommitment;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Rfq;
use App\Models\StockMovement;
use App\Models\Subcontractor;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Models\VendorQuotation;
use App\Services\ApprovalService;
use App\Services\BudgetService;
use App\Services\ProcurementService;
use App\Support\Tenancy\TenantContext;

it('blocks PO exceeding remaining budget unless elevated approval is granted, and posts commitment and stock on GRN', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('Proc Co', 'Owner');
    $officer = addUserToCompany($company, 'Procurement Officer');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $owner, $officer): void {
        $procurement = app(ProcurementService::class);
        $budgetService = app(BudgetService::class);

        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-PROC', 'name' => 'Logistics Hub']);

        // Budget of 50,000 ETB for Materials
        BoqItem::create([
            'project_id' => $project->id,
            'cost_code_id' => $matCode->id,
            'item_code' => 'MAT-1',
            'description' => 'Cement',
            'unit' => 'bag',
            'quantity' => 50,
            'unit_rate' => 1000,
        ]);
        $budget = $budgetService->createFromBoq($project, $owner, 'Base Budget');
        $budgetService->approveBudget($budget, $owner);

        $vendor = Vendor::create(['code' => 'VND-1', 'name' => 'Mugher Cement']);
        $procurement->evaluateVendor($vendor, $officer, 5, 4, 5, $project->id);
        expect((float) $vendor->fresh()->rating)->toBe(4.67);

        // RFQ & Quotation of 65,000 (exceeds 50,000 budget by 15,000!)
        $rfq = Rfq::create([
            'project_id' => $project->id,
            'rfq_number' => 'RFQ-001',
            'title' => 'Cement Supply',
            'status' => 'sent',
        ]);

        $quote = VendorQuotation::create([
            'rfq_id' => $rfq->id,
            'vendor_id' => $vendor->id,
            'quotation_number' => 'Q-001',
            'quoted_total' => 65000,
            'delivery_days' => 5,
        ]);
        $quote->items()->create([
            'description' => 'OPC Cement',
            'unit' => 'bag',
            'quantity' => 65,
            'unit_price' => 1000,
            'total_price' => 65000,
        ]);

        $comparison = $procurement->compareQuotations($rfq);
        expect($comparison[0]['is_lowest_price'])->toBeTrue();

        $po = $procurement->createPoFromQuotation($quote, $matCode->id);
        expect($po->exceeds_budget)->toBeTrue()
            ->and((float) $po->budget_overrun_amount)->toBe(15000.0);

        // Submitting without PO_ELEVATED workflow throws
        expect(fn () => $procurement->submitPoForApproval($po, $officer))
            ->toThrow(InvalidArgumentException::class);

        // Configure PO_ELEVATED workflow requiring Owner approval
        $elevated = ApprovalWorkflow::create([
            'company_id' => $company->id,
            'name' => 'Elevated PO Approval',
            'code' => 'PO_ELEVATED',
            'approvable_type' => PurchaseOrder::class,
            'is_active' => true,
        ]);
        $elevated->steps()->create([
            'step_order' => 1,
            'name' => 'Owner Overrun Sign-off',
            'role_name' => 'Owner',
            'is_required' => true,
        ]);

        $req = $procurement->submitPoForApproval($po, $officer);
        app(ApprovalService::class)->approve($req, $owner, 'Overrun approved');

        expect($po->fresh()->status)->toBe('approved')
            ->and(CostCommitment::query()->where('reference_number', $po->po_number)->exists())->toBeTrue();

        // Receive goods -> creates GRN and StockMovement
        $poItem = $po->items->first();
        $grn = $procurement->receiveGoods($po->fresh(), [
            ['purchase_order_item_id' => $poItem->id, 'quantity_received' => 65],
        ], $officer);

        expect($po->fresh()->status)->toBe('received')
            ->and(StockMovement::query()->where('grn_id', $grn->id)->sum('quantity'))->toEqual(65);
    });
});

it('performs 3-way matching between PO, GRN, and VendorBill', function () {
    ['company' => $company, 'user' => $officer] = createCompanyWithUser('Match Co', 'Procurement Officer');

    app(TenantContext::class)->runAs($company->id, function () use ($officer): void {
        $procurement = app(ProcurementService::class);
        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-3WM', 'name' => '3-Way Match Project']);
        $vendor = Vendor::create(['code' => 'VND-2', 'name' => 'Habesha Steel']);

        $po = PurchaseOrder::create([
            'project_id' => $project->id,
            'cost_code_id' => $matCode->id,
            'vendor_id' => $vendor->id,
            'po_number' => 'PO-3WM-1',
            'order_date' => now()->toDateString(),
            'total_amount' => 40000,
            'status' => 'approved',
        ]);
        $poItem = $po->items()->create([
            'description' => 'Rebar 12mm',
            'unit' => 'pcs',
            'quantity' => 40,
            'unit_price' => 1000,
            'total_price' => 40000,
        ]);

        // Partial receipt of 30 pcs (30,000 ETB)
        $procurement->receiveGoods($po, [
            ['purchase_order_item_id' => $poItem->id, 'quantity_received' => 30],
        ], $officer);

        // Bill for 40,000 fails 3-way match against GRN (30,000)
        $mismatchedBill = VendorBill::create([
            'project_id' => $project->id,
            'cost_code_id' => $matCode->id,
            'vendor_name' => $vendor->name,
            'bill_number' => 'BILL-MISMATCH',
            'bill_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'subtotal' => 40000,
        ]);

        $mismatch = $procurement->threeWayMatch($po, $mismatchedBill);
        expect($mismatch['matched'])->toBeFalse()
            ->and($mismatch['grn_amount'])->toBe(30000.0)
            ->and($mismatch['discrepancies'])->not->toBeEmpty();

        // Receive remaining 10 pcs -> GRN total = 40,000 -> 3-way match passes!
        $procurement->receiveGoods($po->fresh(), [
            ['purchase_order_item_id' => $poItem->id, 'quantity_received' => 10],
        ], $officer);

        $match = $procurement->threeWayMatch($po->fresh(), $mismatchedBill);
        expect($match['matched'])->toBeTrue()
            ->and($match['discrepancies'])->toBeEmpty();
    });
});

it('manages subcontracts, variations, and payment certificates linked to AP', function () {
    ['company' => $company, 'user' => $pm] = createCompanyWithUser('Sub Co', 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($pm): void {
        $procurement = app(ProcurementService::class);
        $subCode = CostCode::query()->where('code', '04-SUB')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-SUB', 'name' => 'Hotel Project']);
        $subcontractor = Subcontractor::create(['code' => 'SUB-10', 'name' => 'Ethio Glazing PLC']);

        $subcontract = $procurement->createSubcontract($project, $subcontractor, [
            'cost_code_id' => $subCode->id,
            'contract_number' => 'SC-001',
            'title' => 'Curtain Wall Facade',
            'contract_value' => 200000,
            'retention_percent' => 10,
        ]);

        $subcontract->variations()->create([
            'variation_number' => 'VO-1',
            'description' => 'Extra skylight',
            'amount_delta' => 50000,
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        expect($subcontract->revisedContractValue())->toBe(250000.0);

        // Certify 40% of 250,000 = 100,000 gross, 10% retention = 10,000 -> 90,000 net payable
        $cert = $procurement->certifySubcontract($subcontract, 40, $pm);

        expect((float) $cert->gross_amount)->toBe(100000.0)
            ->and((float) $cert->retention_amount)->toBe(10000.0)
            ->and((float) $cert->net_payable)->toBe(90000.0)
            ->and($cert->vendorBill)->not->toBeNull()
            ->and($cert->vendorBill->status)->toBe('posted');
    });
});
