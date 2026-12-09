<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasAttachments;
use App\Services\BudgetService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model implements Approvable
{
    use Auditable;
    use BelongsToCompany;
    use HasApprovals;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'cost_code_id',
        'wbs_item_id',
        'vendor_id',
        'purchase_requisition_id',
        'vendor_quotation_id',
        'po_number',
        'order_date',
        'expected_delivery_date',
        'total_amount',
        'currency',
        'exceeds_budget',
        'budget_overrun_amount',
        'approval_status',
        'status',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_delivery_date' => 'date',
            'total_amount' => 'decimal:2',
            'exceeds_budget' => 'boolean',
            'budget_overrun_amount' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function getApprovableAmount(): float
    {
        return (float) $this->total_amount;
    }

    public function onApprovalCompleted(ApprovalRequest $request): void
    {
        $this->update([
            'approval_status' => 'approved',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $exists = CostCommitment::query()
            ->where('project_id', $this->project_id)
            ->where('reference_number', $this->po_number)
            ->exists();

        if (! $exists) {
            app(BudgetService::class)->postCommitment($this->project, [
                'wbs_item_id' => $this->wbs_item_id,
                'cost_code_id' => $this->cost_code_id,
                'type' => 'po',
                'reference_number' => $this->po_number,
                'vendor_name' => $this->vendor?->name,
                'description' => "Approved PO {$this->po_number}",
                'amount' => (float) $this->total_amount,
                'currency' => $this->currency,
                'committed_date' => $this->order_date?->toDateString() ?? now()->toDateString(),
            ]);
        }
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function grns(): HasMany
    {
        return $this->hasMany(GoodsReceiptNote::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
