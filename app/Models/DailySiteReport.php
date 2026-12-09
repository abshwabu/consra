<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DailySiteReport extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'submitted_by',
        'report_date',
        'weather',
        'workforce_count',
        'equipment_summary',
        'work_done',
        'materials_used',
        'issues',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'workforce_count' => 'integer',
            'equipment_summary' => 'array',
            'materials_used' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
