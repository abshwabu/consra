<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class VendorPerformance extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'vendor_type',
        'vendor_id',
        'project_id',
        'delivery_score',
        'quality_score',
        'price_score',
        'overall_score',
        'notes',
        'evaluated_by',
        'evaluated_at',
    ];

    protected function casts(): array
    {
        return [
            'delivery_score' => 'integer',
            'quality_score' => 'integer',
            'price_score' => 'integer',
            'overall_score' => 'decimal:2',
            'evaluated_at' => 'datetime',
        ];
    }

    public function vendor(): MorphTo
    {
        return $this->morphTo();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
