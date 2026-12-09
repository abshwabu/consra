<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasComments;
use App\Services\BudgetService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BudgetChangeRequest extends Model implements Approvable
{
    use Auditable;
    use BelongsToCompany;
    use HasApprovals;
    use HasComments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'project_budget_id',
        'budget_line_id',
        'wbs_item_id',
        'cost_code_id',
        'requested_by',
        'reference_number',
        'title',
        'reason',
        'amount_delta',
        'currency',
        'approval_status',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_delta' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function getApprovableAmount(): float
    {
        return abs((float) $this->amount_delta);
    }

    public function onApprovalCompleted(ApprovalRequest $request): void
    {
        $this->update([
            'approval_status' => 'approved',
            'approved_at' => now(),
        ]);

        app(BudgetService::class)->applyApprovedChangeRequest($this);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function projectBudget(): BelongsTo
    {
        return $this->belongsTo(ProjectBudget::class);
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
