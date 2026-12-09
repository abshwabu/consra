<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CostActual extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'budget_line_id',
        'wbs_item_id',
        'cost_code_id',
        'commitment_id',
        'source_type',
        'reference_number',
        'description',
        'amount',
        'currency',
        'incurred_date',
        'posted_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'incurred_date' => 'date',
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

    public function wbsItem(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class);
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(CostCommitment::class, 'commitment_id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
