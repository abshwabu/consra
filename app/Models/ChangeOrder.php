<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasComments;
use App\Services\SiteOperationsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChangeOrder extends Model implements Approvable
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
        'co_number',
        'title',
        'description',
        'cost_impact',
        'schedule_impact_days',
        'approval_status',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'cost_impact' => 'decimal:2',
            'schedule_impact_days' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function getApprovableAmount(): float
    {
        return abs((float) $this->cost_impact);
    }

    public function onApprovalCompleted(ApprovalRequest $request): void
    {
        $this->update([
            'approval_status' => 'approved',
            'approved_at' => now(),
        ]);

        app(SiteOperationsService::class)->applyApprovedChangeOrder($this);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function wbsItem(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
