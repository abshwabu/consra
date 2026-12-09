<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subcontract extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'subcontractor_id',
        'cost_code_id',
        'wbs_item_id',
        'contract_number',
        'title',
        'scope',
        'contract_value',
        'retention_percent',
        'start_date',
        'end_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'contract_value' => 'decimal:2',
            'retention_percent' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function subcontractor(): BelongsTo
    {
        return $this->belongsTo(Subcontractor::class);
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }

    public function variations(): HasMany
    {
        return $this->hasMany(SubcontractVariation::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(SubcontractorCertificate::class);
    }

    public function revisedContractValue(): float
    {
        $approvedVariations = (float) $this->variations()->where('status', 'approved')->sum('amount_delta');

        return round((float) $this->contract_value + $approvedVariations, 2);
    }
}
