<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BoqItem extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'wbs_item_id',
        'cost_code_id',
        'item_code',
        'description',
        'unit',
        'quantity',
        'unit_rate',
        'markup_percent',
        'base_amount',
        'total_amount',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_rate' => 'decimal:4',
            'markup_percent' => 'decimal:2',
            'base_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (BoqItem $item): void {
            $base = round((float) $item->quantity * (float) $item->unit_rate, 2);
            $markup = round($base * ((float) $item->markup_percent / 100), 2);
            $item->base_amount = $base;
            $item->total_amount = round($base + $markup, 2);
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function wbsItem(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class);
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }
}
