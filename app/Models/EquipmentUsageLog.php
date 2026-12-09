<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EquipmentUsageLog extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'equipment_id',
        'project_id',
        'wbs_item_id',
        'cost_code_id',
        'operator_id',
        'log_date',
        'hours_used',
        'fuel_liters',
        'fuel_cost',
        'equipment_charge',
        'total_cost',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'hours_used' => 'decimal:2',
            'fuel_liters' => 'decimal:2',
            'fuel_cost' => 'decimal:2',
            'equipment_charge' => 'decimal:2',
            'total_cost' => 'decimal:2',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
