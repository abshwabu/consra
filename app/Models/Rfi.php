<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasComments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Rfi extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use HasComments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'rfi_number',
        'subject',
        'question',
        'asked_by',
        'assigned_to',
        'due_date',
        'response',
        'responded_by',
        'responded_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'responded_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
