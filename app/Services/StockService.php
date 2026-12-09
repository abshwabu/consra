<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\CostCode;
use App\Models\Item;
use App\Models\Project;
use App\Models\StockAlert;
use App\Models\StockMovement;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WbsItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    public function __construct(
        private readonly BudgetService $budgetService,
    ) {}

    public function receive(
        Warehouse $warehouse,
        Item $item,
        float $quantity,
        float $unitCost,
        User $actor,
        ?string $unit = null,
        array $meta = [],
    ): StockMovement {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Receipt quantity must be greater than zero.');
        }

        $baseQty = $item->toBaseQuantity($quantity, $unit);
        $factor = $baseQty / $quantity;
        $baseUnitCost = $factor > 0 ? round($unitCost / $factor, 4) : $unitCost;

        return DB::transaction(function () use ($warehouse, $item, $baseQty, $baseUnitCost, $actor, $meta): StockMovement {
            $stock = $this->getOrCreateStock($warehouse, $item);

            $oldQty = (float) $stock->quantity_on_hand;
            $oldValue = (float) $stock->total_value;
            $addedValue = round($baseQty * $baseUnitCost, 2);

            $newQty = round($oldQty + $baseQty, 4);
            $newValue = round($oldValue + $addedValue, 2);
            $newAvg = $newQty > 0 ? round($newValue / $newQty, 4) : $baseUnitCost;

            $stock->update([
                'quantity_on_hand' => $newQty,
                'average_unit_cost' => $newAvg,
                'total_value' => $newValue,
            ]);

            return StockMovement::create([
                'company_id' => $warehouse->company_id,
                'project_id' => $meta['project_id'] ?? $warehouse->project_id,
                'grn_id' => $meta['grn_id'] ?? null,
                'item_id' => $item->id,
                'warehouse_id' => $warehouse->id,
                'reference_number' => $meta['reference_number'] ?? ('RCV-' . strtoupper(uniqid())),
                'item_code' => $item->sku,
                'description' => $item->name,
                'unit' => $item->base_unit,
                'quantity' => $baseQty,
                'signed_quantity' => $baseQty,
                'unit_cost' => $baseUnitCost,
                'total_cost' => $addedValue,
                'movement_type' => $meta['movement_type'] ?? 'receipt',
                'notes' => $meta['notes'] ?? null,
                'created_by' => $actor->id,
                'moved_at' => now(),
            ]);
        });
    }

    public function issueToTask(
        Warehouse $warehouse,
        Item $item,
        Project $project,
        WbsItem $wbsItem,
        CostCode $costCode,
        float $quantity,
        User $actor,
        ?string $unit = null,
        ?int $boqItemId = null,
        ?string $notes = null,
    ): StockMovement {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Issue quantity must be greater than zero.');
        }

        $baseQty = $item->toBaseQuantity($quantity, $unit);

        return DB::transaction(function () use ($warehouse, $item, $project, $wbsItem, $costCode, $baseQty, $actor, $boqItemId, $notes): StockMovement {
            $stock = $this->getOrCreateStock($warehouse, $item);

            if ((float) $stock->quantity_on_hand < $baseQty) {
                throw new InvalidArgumentException("Insufficient stock for {$item->name} in {$warehouse->name}.");
            }

            $unitCost = (float) $stock->average_unit_cost;
            $issueValue = round($baseQty * $unitCost, 2);
            $newQty = round((float) $stock->quantity_on_hand - $baseQty, 4);

            $stock->update([
                'quantity_on_hand' => $newQty,
                'total_value' => round($newQty * $unitCost, 2),
            ]);

            $ref = 'ISS-' . strtoupper(uniqid());

            $movement = StockMovement::create([
                'company_id' => $warehouse->company_id,
                'project_id' => $project->id,
                'item_id' => $item->id,
                'warehouse_id' => $warehouse->id,
                'wbs_item_id' => $wbsItem->id,
                'cost_code_id' => $costCode->id,
                'boq_item_id' => $boqItemId,
                'reference_number' => $ref,
                'item_code' => $item->sku,
                'description' => $item->name,
                'unit' => $item->base_unit,
                'quantity' => $baseQty,
                'signed_quantity' => -$baseQty,
                'unit_cost' => $unitCost,
                'total_cost' => $issueValue,
                'movement_type' => 'issue',
                'notes' => $notes,
                'created_by' => $actor->id,
                'moved_at' => now(),
            ]);

            // Post material cost to project budget actuals automatically
            if ($issueValue > 0) {
                $this->budgetService->postActual($project, $actor, [
                    'wbs_item_id' => $wbsItem->id,
                    'cost_code_id' => $costCode->id,
                    'source_type' => 'material_issue',
                    'reference_number' => $ref,
                    'description' => "Material Issue: {$item->name} ({$baseQty} {$item->base_unit})",
                    'amount' => $issueValue,
                    'incurred_date' => now()->toDateString(),
                ]);
            }

            $this->checkMinStockAlert($warehouse, $item, $newQty);

            return $movement;
        });
    }

    /**
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function transfer(
        Warehouse $from,
        Warehouse $to,
        Item $item,
        float $quantity,
        User $actor,
        ?string $notes = null,
    ): array {
        if ($from->id === $to->id) {
            throw new InvalidArgumentException('Source and destination warehouses must differ.');
        }

        return DB::transaction(function () use ($from, $to, $item, $quantity, $actor, $notes): array {
            $sourceStock = $this->getOrCreateStock($from, $item);
            if ((float) $sourceStock->quantity_on_hand < $quantity) {
                throw new InvalidArgumentException("Insufficient stock in {$from->name} for transfer.");
            }

            $unitCost = (float) $sourceStock->average_unit_cost;
            $transferValue = round($quantity * $unitCost, 2);
            $newSourceQty = round((float) $sourceStock->quantity_on_hand - $quantity, 4);

            $sourceStock->update([
                'quantity_on_hand' => $newSourceQty,
                'total_value' => round($newSourceQty * $unitCost, 2),
            ]);

            $ref = 'TRF-' . strtoupper(uniqid());

            $out = StockMovement::create([
                'company_id' => $from->company_id,
                'project_id' => $from->project_id,
                'item_id' => $item->id,
                'warehouse_id' => $from->id,
                'destination_warehouse_id' => $to->id,
                'reference_number' => $ref,
                'item_code' => $item->sku,
                'description' => $item->name,
                'unit' => $item->base_unit,
                'quantity' => $quantity,
                'signed_quantity' => -$quantity,
                'unit_cost' => $unitCost,
                'total_cost' => $transferValue,
                'movement_type' => 'transfer_out',
                'notes' => $notes,
                'created_by' => $actor->id,
                'moved_at' => now(),
            ]);

            $in = $this->receive($to, $item, $quantity, $unitCost, $actor, null, [
                'movement_type' => 'transfer_in',
                'reference_number' => $ref,
                'notes' => $notes ?? "Transfer from {$from->name}",
            ]);

            $this->checkMinStockAlert($from, $item, $newSourceQty);

            return ['out' => $out, 'in' => $in];
        });
    }

    public function returnMaterial(
        Warehouse $warehouse,
        Item $item,
        Project $project,
        float $quantity,
        User $actor,
        ?WbsItem $wbsItem = null,
        ?string $notes = null,
    ): StockMovement {
        $stock = $this->getOrCreateStock($warehouse, $item);
        $unitCost = (float) ($stock->average_unit_cost ?: $item->standard_rate);

        return $this->receive($warehouse, $item, $quantity, $unitCost, $actor, null, [
            'project_id' => $project->id,
            'movement_type' => 'return',
            'notes' => $notes ?? ($wbsItem ? "Return from {$wbsItem->title}" : 'Site return'),
        ]);
    }

    public function adjust(
        Warehouse $warehouse,
        Item $item,
        float $quantityDelta,
        User $actor,
        string $reason = 'Stock adjustment',
        bool $isWastage = false,
    ): StockMovement {
        if ($quantityDelta == 0.0) {
            throw new InvalidArgumentException('Adjustment quantity delta cannot be zero.');
        }

        return DB::transaction(function () use ($warehouse, $item, $quantityDelta, $actor, $reason, $isWastage): StockMovement {
            $stock = $this->getOrCreateStock($warehouse, $item);
            $newQty = round((float) $stock->quantity_on_hand + $quantityDelta, 4);

            if ($newQty < 0) {
                throw new InvalidArgumentException('Adjustment cannot result in negative stock.');
            }

            $unitCost = (float) ($stock->average_unit_cost ?: $item->standard_rate);
            $stock->update([
                'quantity_on_hand' => $newQty,
                'total_value' => round($newQty * $unitCost, 2),
            ]);

            $movement = StockMovement::create([
                'company_id' => $warehouse->company_id,
                'project_id' => $warehouse->project_id,
                'item_id' => $item->id,
                'warehouse_id' => $warehouse->id,
                'reference_number' => ($isWastage ? 'WST-' : 'ADJ-') . strtoupper(uniqid()),
                'item_code' => $item->sku,
                'description' => $item->name,
                'unit' => $item->base_unit,
                'quantity' => abs($quantityDelta),
                'signed_quantity' => $quantityDelta,
                'unit_cost' => $unitCost,
                'total_cost' => round(abs($quantityDelta) * $unitCost, 2),
                'movement_type' => $isWastage ? 'wastage' : 'adjustment',
                'wastage_reason' => $isWastage ? $reason : null,
                'notes' => $reason,
                'created_by' => $actor->id,
                'moved_at' => now(),
            ]);

            if ($quantityDelta < 0) {
                $this->checkMinStockAlert($warehouse, $item, $newQty);
            }

            return $movement;
        });
    }

    /**
     * @param  list<array{item_id: int, counted_quantity: float}>  $counts
     */
    public function recordAndCompleteStockTake(Warehouse $warehouse, array $counts, User $actor, ?string $notes = null): StockTake
    {
        return DB::transaction(function () use ($warehouse, $counts, $actor, $notes): StockTake {
            $take = StockTake::create([
                'company_id' => $warehouse->company_id,
                'warehouse_id' => $warehouse->id,
                'reference_number' => 'ST-' . strtoupper(uniqid()),
                'counted_date' => now()->toDateString(),
                'status' => 'completed',
                'conducted_by' => $actor->id,
                'notes' => $notes,
            ]);

            foreach ($counts as $row) {
                $item = Item::query()->findOrFail($row['item_id']);
                $stock = $this->getOrCreateStock($warehouse, $item);
                $systemQty = (float) $stock->quantity_on_hand;
                $countedQty = (float) $row['counted_quantity'];
                $variance = round($countedQty - $systemQty, 4);

                StockTakeItem::create([
                    'stock_take_id' => $take->id,
                    'item_id' => $item->id,
                    'system_quantity' => $systemQty,
                    'counted_quantity' => $countedQty,
                    'variance_quantity' => $variance,
                ]);

                if ($variance != 0.0) {
                    $this->adjust($warehouse, $item, $variance, $actor, "Stock-take {$take->reference_number}");
                }
            }

            return $take->load('items');
        });
    }

    /**
     * @return array{quantity_on_hand: float, average_unit_cost: float, total_value: float, ledger_sum: float}
     */
    public function balance(Warehouse $warehouse, Item $item): array
    {
        $stock = $this->getOrCreateStock($warehouse, $item);
        $ledgerSum = (float) StockMovement::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('item_id', $item->id)
            ->sum('signed_quantity');

        return [
            'quantity_on_hand' => round((float) $stock->quantity_on_hand, 4),
            'average_unit_cost' => round((float) $stock->average_unit_cost, 4),
            'total_value' => round((float) $stock->total_value, 2),
            'ledger_sum' => round($ledgerSum, 4),
        ];
    }

    /**
     * Compare BOQ planned quantities against actual material issues & wastage.
     *
     * @return list<array<string, mixed>>
     */
    public function boqMaterialVariance(Project $project): array
    {
        $boqItems = BoqItem::query()->where('project_id', $project->id)->get();

        return $boqItems->map(function (BoqItem $boq): array {
            $issued = (float) StockMovement::query()
                ->where('boq_item_id', $boq->id)
                ->where('movement_type', 'issue')
                ->sum('quantity');

            $wastage = (float) StockMovement::query()
                ->where('boq_item_id', $boq->id)
                ->where('movement_type', 'wastage')
                ->sum('quantity');

            $planned = (float) $boq->quantity;

            return [
                'boq_item_id' => $boq->id,
                'item_code' => $boq->item_code,
                'description' => $boq->description,
                'unit' => $boq->unit,
                'planned_quantity' => $planned,
                'issued_quantity' => round($issued, 4),
                'wastage_quantity' => round($wastage, 4),
                'variance_quantity' => round($planned - ($issued + $wastage), 4),
            ];
        })->values()->all();
    }

    public function generateBarcodeSvg(string $code, string $label): string
    {
        $bars = '';
        $x = 12;
        foreach (str_split($code) as $char) {
            $ord = ord($char);
            $w1 = ($ord % 3) + 1;
            $w2 = (($ord >> 2) % 2) + 1;
            $bars .= "<rect x=\"{$x}\" y=\"10\" width=\"{$w1}\" height=\"45\" fill=\"#0f172a\"/>";
            $x += $w1 + $w2 + 1;
        }
        $width = max(180, $x + 12);
        $safeCode = htmlspecialchars($code, ENT_XML1);
        $safeLabel = htmlspecialchars($label, ENT_XML1);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="85" viewBox="0 0 {$width} 85">
  <rect width="100%" height="100%" fill="#ffffff" stroke="#cbd5e1"/>
  {$bars}
  <text x="12" y="68" font-family="monospace" font-size="10" fill="#0f172a">{$safeCode}</text>
  <text x="12" y="80" font-family="sans-serif" font-size="9" fill="#475569">{$safeLabel}</text>
</svg>
SVG;
    }

    private function getOrCreateStock(Warehouse $warehouse, Item $item): WarehouseStock
    {
        return WarehouseStock::query()->firstOrCreate(
            ['warehouse_id' => $warehouse->id, 'item_id' => $item->id],
            [
                'company_id' => $warehouse->company_id,
                'quantity_on_hand' => 0,
                'average_unit_cost' => 0,
                'total_value' => 0,
            ]
        );
    }

    private function checkMinStockAlert(Warehouse $warehouse, Item $item, float $newQty): void
    {
        if ((float) $item->min_stock_level > 0 && $newQty <= (float) $item->min_stock_level) {
            StockAlert::create([
                'company_id' => $warehouse->company_id,
                'warehouse_id' => $warehouse->id,
                'item_id' => $item->id,
                'quantity_on_hand' => $newQty,
                'min_stock_level' => $item->min_stock_level,
                'message' => "Low stock: {$item->name} in {$warehouse->name} is at {$newQty} {$item->base_unit} (min: {$item->min_stock_level}).",
                'triggered_at' => now(),
            ]);
        }
    }
}
