<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalWorkflowStep extends Model
{
    use Auditable;

    protected $fillable = [
        'workflow_id',
        'step_order',
        'name',
        'role_name',
        'min_amount',
        'max_amount',
        'is_required',
        'allow_self_approval',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'min_amount' => 'decimal:2',
            'max_amount' => 'decimal:2',
            'is_required' => 'boolean',
            'allow_self_approval' => 'boolean',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'workflow_id');
    }

    public function appliesToAmount(float $amount): bool
    {
        if (! $this->is_required) {
            return false;
        }

        if ($this->min_amount !== null && $amount < (float) $this->min_amount) {
            return false;
        }

        if ($this->max_amount !== null && $amount > (float) $this->max_amount) {
            return false;
        }

        return true;
    }
}
