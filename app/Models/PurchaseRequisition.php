<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasComments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseRequisition extends Model implements Approvable
{
    use Auditable;
    use BelongsToCompany;
    use HasApprovals;
    use HasComments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'cost_code_id',
        'wbs_item_id',
        'requested_by',
        'pr_number',
        'title',
        'needed_by_date',
        'estimated_total',
        'currency',
        'approval_status',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'needed_by_date' => 'date',
            'estimated_total' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function getApprovableAmount(): float
    {
        return (float) $this->estimated_total;
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionItem::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }
}
