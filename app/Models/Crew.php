<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Crew extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'lead_user_id',
        'trade',
        'member_count',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'member_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_user_id');
    }

    public function taskAssignments(): MorphMany
    {
        return $this->morphMany(TaskAssignment::class, 'assignee');
    }
}
