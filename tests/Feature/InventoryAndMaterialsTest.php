<?php

use App\Models\BoqItem;
use App\Models\CostActual;
use App\Models\CostCode;
use App\Models\Item;
use App\Models\Project;
use App\Models\StockAlert;
use App\Models\Warehouse;
use App\Models\WbsItem;
use App\Services\BudgetService;
use App\Services\StockService;
use App\Support\Tenancy\TenantContext;
use Laravel\Sanctum\Sanctum;

it('calculates weighted average cost, unit conversions, and maintains ledger balance equal to sum of movements', function () {
    ['company' => $company, 'user' => $storekeeper] = createCompanyWithUser('Stock Co', 'Storekeeper');

    app(TenantContext::class)->runAs($company->id, function () use ($storekeeper): void {
        $stockService = app(StockService::class);
        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();

        $item = Item::create([
            'cost_code_id' => $matCode->id,
            'sku' => 'RBR-16',
            'name' => 'Deformed Rebar 16mm',
            'base_unit' => 'kg',
            'standard_rate' => 100,
            'min_stock_level' => 500,
        ]);

        // 1 ton = 1000 kg
        $item->unitConversions()->create(['unit_name' => 'ton', 'factor_to_base' => 1000]);

        $central = Warehouse::create(['code' => 'WH-MAIN', 'name' => 'Central Yard', 'type' => 'central']);
        $siteStore = Warehouse::create(['code' => 'WH-SITE1', 'name' => 'Site A Store', 'type' => 'site_store']);

        // Receive 1000 kg @ 100 ETB/kg (100,000)
        $stockService->receive($central, $item, 1, 100000, $storekeeper, 'ton');
        // Receive 1000 kg @ 200 ETB/kg (200,000) -> weighted avg = 150 ETB/kg
        $stockService->receive($central, $item, 1000, 200, $storekeeper, 'kg');

        $bal = $stockService->balance($central, $item);
        expect($bal['quantity_on_hand'])->toBe(2000.0)
            ->and($bal['average_unit_cost'])->toBe(150.0)
            ->and($bal['ledger_sum'])->toBe(2000.0);

        // Transfer 500 kg to Site A Store
        $stockService->transfer($central, $siteStore, $item, 500, $storekeeper);
        // Wastage 50 kg in Central
        $stockService->adjust($central, $item, -50, $storekeeper, 'Rust damage', isWastage: true);

        $centralBal = $stockService->balance($central, $item);
        $siteBal = $stockService->balance($siteStore, $item);

        expect($centralBal['quantity_on_hand'])->toBe(1450.0)
            ->and($centralBal['ledger_sum'])->toBe(1450.0)
            ->and($siteBal['quantity_on_hand'])->toBe(500.0)
            ->and($siteBal['average_unit_cost'])->toBe(150.0)
            ->and($siteBal['ledger_sum'])->toBe(500.0);
    });
});

it('posts project cost actuals automatically when issuing material to a task and triggers min stock alerts', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('Issue Co', 'Owner');
    $storekeeper = addUserToCompany($company, 'Storekeeper');

    app(TenantContext::class)->runAs($company->id, function () use ($owner, $storekeeper): void {
        $stockService = app(StockService::class);
        $budgetService = app(BudgetService::class);
        $matCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();

        $project = Project::create(['code' => 'PRJ-MAT', 'name' => 'Clinic Construction']);
        $task = WbsItem::create([
            'project_id' => $project->id,
            'node_type' => WbsItem::TYPE_TASK,
            'code' => '1.1',
            'title' => 'Foundation Pour',
        ]);

        $boq = BoqItem::create([
            'project_id' => $project->id,
            'wbs_item_id' => $task->id,
            'cost_code_id' => $matCode->id,
            'item_code' => 'CEM-01',
            'description' => 'OPC Cement 50kg',
            'unit' => 'bag',
            'quantity' => 100,
            'unit_rate' => 1000,
        ]);

        $budget = $budgetService->createFromBoq($project, $owner, 'Base Budget');
        $budgetService->approveBudget($budget, $owner);

        $item = Item::create([
            'cost_code_id' => $matCode->id,
            'sku' => 'CEM-OPC',
            'name' => 'OPC Cement 50kg',
            'base_unit' => 'bag',
            'min_stock_level' => 25,
        ]);

        $siteStore = Warehouse::create([
            'project_id' => $project->id,
            'code' => 'ST-CLINIC',
            'name' => 'Clinic Site Store',
            'type' => 'site_store',
        ]);

        $stockService->receive($siteStore, $item, 100, 950, $storekeeper);

        // Issue 80 bags @ 950 = 76,000 ETB -> remaining = 20 (<= 25 min_stock_level!)
        $stockService->issueToTask($siteStore, $item, $project, $task, $matCode, 80, $storekeeper, 'bag', $boq->id);

        $actual = CostActual::query()->where('project_id', $project->id)->where('source_type', 'material_issue')->first();
        $report = $budgetService->varianceReport($project);
        $boqVar = $stockService->boqMaterialVariance($project);

        expect($actual)->not->toBeNull()
            ->and((float) $actual->amount)->toBe(76000.0)
            ->and($report['summary']['total_actual'])->toBe(76000.0)
            ->and(StockAlert::query()->where('item_id', $item->id)->count())->toBe(1)
            ->and($boqVar[0]['issued_quantity'])->toBe(80.0)
            ->and($boqVar[0]['variance_quantity'])->toBe(20.0);

        // Stock-take records variance and adjusts ledger
        $take = $stockService->recordAndCompleteStockTake($siteStore, [
            ['item_id' => $item->id, 'counted_quantity' => 18],
        ], $storekeeper, 'Monthly count');

        expect((float) $take->items->first()->variance_quantity)->toBe(-2.0)
            ->and($stockService->balance($siteStore, $item)['quantity_on_hand'])->toBe(18.0)
            ->and($stockService->balance($siteStore, $item)['ledger_sum'])->toBe(18.0);
    });
});

it('serves SVG barcode labels for items and warehouses via API', function () {
    ['company' => $company, 'user' => $storekeeper] = createCompanyWithUser('Label Co', 'Storekeeper');

    $item = app(TenantContext::class)->runAs($company->id, fn () => Item::create([
        'sku' => 'LBL-01',
        'name' => 'Safety Helmet',
        'base_unit' => 'pcs',
    ]));

    Sanctum::actingAs($storekeeper);

    $this->get("/api/v1/inventory/items/{$item->id}/label")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml');
});
