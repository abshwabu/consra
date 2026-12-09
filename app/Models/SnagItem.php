<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SnagItem extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'wbs_item_id',
        'title',
        'location',
        'description',
        'assigned_to',
        'deadline',
        'status',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'deadline' => 'date',
            'resolved_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
