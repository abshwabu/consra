<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetAlert extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'project_id',
        'budget_line_id',
        'level',
        'threshold_percent',
        'utilization_percent',
        'message',
        'triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'threshold_percent' => 'decimal:2',
            'utilization_percent' => 'decimal:2',
            'triggered_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }
}
