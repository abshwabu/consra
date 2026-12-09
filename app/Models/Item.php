<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'category_id',
        'cost_code_id',
        'sku',
        'barcode',
        'name',
        'description',
        'base_unit',
        'standard_rate',
        'min_stock_level',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'standard_rate' => 'decimal:4',
            'min_stock_level' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Item $item): void {
            if (empty($item->barcode)) {
                $item->barcode = 'ITM-' . strtoupper($item->sku);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ItemUnitConversion::class);
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function toBaseQuantity(float $quantity, ?string $unit = null): float
    {
        if ($unit === null || strcasecmp($unit, $this->base_unit) === 0) {
            return $quantity;
        }

        $conversion = $this->unitConversions()->where('unit_name', $unit)->first();
        if (! $conversion) {
            return $quantity;
        }

        return round($quantity * (float) $conversion->factor_to_base, 4);
    }
}
