<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskDependency extends Model
{
    use Auditable;
    use BelongsToCompany;

    public const TYPES = ['FS', 'SS', 'FF', 'SF'];

    protected $fillable = [
        'company_id',
        'project_id',
        'predecessor_id',
        'successor_id',
        'type',
        'lag_days',
    ];

    protected function casts(): array
    {
        return [
            'lag_days' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class, 'predecessor_id');
    }

    public function successor(): BelongsTo
    {
        return $this->belongsTo(WbsItem::class, 'successor_id');
    }
}
