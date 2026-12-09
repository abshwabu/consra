<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class TaskAssignmentHistory extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'wbs_item_id',
        'raci_role',
        'from_assignee_type',
        'from_assignee_id',
        'to_assignee_type',
        'to_assignee_id',
        'changed_by',
        'reason',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    public function wbsItem(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class);
    }

    public function fromAssignee(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'from_assignee_type', 'from_assignee_id');
    }

    public function toAssignee(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'to_assignee_type', 'to_assignee_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
