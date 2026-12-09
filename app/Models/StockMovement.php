<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'project_id',
        'grn_id',
        'item_id',
        'warehouse_id',
        'destination_warehouse_id',
        'wbs_item_id',
        'cost_code_id',
        'boq_item_id',
        'reference_number',
        'item_code',
        'description',
        'unit',
        'quantity',
        'signed_quantity',
        'unit_cost',
        'total_cost',
        'movement_type',
        'wastage_reason',
        'notes',
        'created_by',
        'moved_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'signed_quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:2',
            'moved_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
