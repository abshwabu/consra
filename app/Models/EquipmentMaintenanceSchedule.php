<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EquipmentMaintenanceSchedule extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'equipment_id',
        'title',
        'schedule_type',
        'interval_days',
        'interval_hours',
        'last_performed_at',
        'last_performed_hours',
        'next_due_date',
        'next_due_hours',
        'is_overdue',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'interval_days' => 'integer',
            'interval_hours' => 'decimal:2',
            'last_performed_at' => 'date',
            'last_performed_hours' => 'decimal:2',
            'next_due_date' => 'date',
            'next_due_hours' => 'decimal:2',
            'is_overdue' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
