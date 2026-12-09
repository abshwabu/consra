<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectRisk extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'wbs_item_id',
        'risk_code',
        'title',
        'category',
        'description',
        'probability',
        'impact',
        'risk_score',
        'severity',
        'status',
        'mitigation_plan',
        'owner_id',
        'identified_date',
        'review_date',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'probability' => 'integer',
            'impact' => 'integer',
            'risk_score' => 'integer',
            'identified_date' => 'date',
            'review_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProjectRisk $risk): void {
            $prob = max(1, min(5, (int) $risk->probability));
            $imp = max(1, min(5, (int) $risk->impact));
            $risk->probability = $prob;
            $risk->impact = $imp;
            $risk->risk_score = $prob * $imp;
            $risk->severity = match (true) {
                $risk->risk_score >= 16 => 'critical',
                $risk->risk_score >= 10 => 'high',
                $risk->risk_score >= 5 => 'medium',
                default => 'low',
            };
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function wbsItem(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
