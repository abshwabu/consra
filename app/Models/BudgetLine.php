<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BudgetLine extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_budget_id',
        'project_id',
        'wbs_item_id',
        'cost_code_id',
        'line_type',
        'description',
        'budget_amount',
        'committed_amount',
        'actual_amount',
        'forecast_to_complete',
        'alert_threshold_warning',
        'alert_threshold_critical',
        'last_alert_level',
    ];

    protected function casts(): array
    {
        return [
            'budget_amount' => 'decimal:2',
            'committed_amount' => 'decimal:2',
            'actual_amount' => 'decimal:2',
            'forecast_to_complete' => 'decimal:2',
            'alert_threshold_warning' => 'decimal:2',
            'alert_threshold_critical' => 'decimal:2',
        ];
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(ProjectBudget::class, 'project_budget_id');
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

    public function commitments(): HasMany
    {
        return $this->hasMany(CostCommitment::class, 'budget_line_id');
    }

    public function actuals(): HasMany
    {
        return $this->hasMany(CostActual::class, 'budget_line_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(BudgetAlert::class, 'budget_line_id');
    }

    public function utilizationPercent(): float
    {
        if ((float) $this->budget_amount <= 0) {
            return 0.0;
        }

        $exposure = max((float) $this->actual_amount, (float) $this->committed_amount);

        return round(($exposure / (float) $this->budget_amount) * 100, 2);
    }
}
