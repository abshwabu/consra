<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Equipment extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $table = 'equipment';

    protected $fillable = [
        'company_id',
        'category_id',
        'cost_code_id',
        'code',
        'name',
        'ownership_type',
        'serial_number',
        'plate_number',
        'manufacturer',
        'model_name',
        'purchase_date',
        'purchase_cost',
        'salvage_value',
        'useful_life_years',
        'depreciation_method',
        'accumulated_depreciation',
        'hourly_rate',
        'daily_rate',
        'current_hours',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'purchase_cost' => 'decimal:2',
            'salvage_value' => 'decimal:2',
            'useful_life_years' => 'integer',
            'accumulated_depreciation' => 'decimal:2',
            'hourly_rate' => 'decimal:2',
            'daily_rate' => 'decimal:2',
            'current_hours' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EquipmentCategory::class, 'category_id');
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(EquipmentAllocation::class);
    }

    public function usageLogs(): HasMany
    {
        return $this->hasMany(EquipmentUsageLog::class);
    }

    public function maintenanceSchedules(): HasMany
    {
        return $this->hasMany(EquipmentMaintenanceSchedule::class);
    }

    public function breakdowns(): HasMany
    {
        return $this->hasMany(EquipmentBreakdown::class);
    }

    public function annualDepreciation(): float
    {
        if ($this->ownership_type !== 'owned' || $this->useful_life_years <= 0) {
            return 0.0;
        }

        if ($this->depreciation_method === 'declining_balance') {
            $nbv = max(0.0, (float) $this->purchase_cost - (float) $this->accumulated_depreciation);

            return round($nbv * (2 / $this->useful_life_years), 2);
        }

        $depreciable = max(0.0, (float) $this->purchase_cost - (float) $this->salvage_value);

        return round($depreciable / $this->useful_life_years, 2);
    }

    public function bookValue(): float
    {
        return round(max(0.0, (float) $this->purchase_cost - (float) $this->accumulated_depreciation), 2);
    }
}
