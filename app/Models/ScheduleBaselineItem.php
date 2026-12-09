<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleBaselineItem extends Model
{
    protected $fillable = [
        'baseline_id',
        'wbs_item_id',
        'planned_start_date',
        'planned_end_date',
        'duration_days',
        'budget_amount',
        'progress_percent',
    ];

    protected function casts(): array
    {
        return [
            'planned_start_date' => 'date',
            'planned_end_date' => 'date',
            'duration_days' => 'integer',
            'budget_amount' => 'decimal:2',
            'progress_percent' => 'decimal:2',
        ];
    }

    public function baseline(): BelongsTo
    {
        return $this->belongsTo(ScheduleBaseline::class, 'baseline_id');
    }

    public function wbsItem(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class, 'wbs_item_id');
    }
}
