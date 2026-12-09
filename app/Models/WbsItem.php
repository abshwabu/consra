<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasComments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WbsItem extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use HasComments;
    use SoftDeletes;

    public const TYPE_PHASE = 'phase';

    public const TYPE_WORK_PACKAGE = 'work_package';

    public const TYPE_TASK = 'task';

    public const TYPE_MILESTONE = 'milestone';

    protected $fillable = [
        'company_id',
        'project_id',
        'parent_id',
        'node_type',
        'code',
        'title',
        'description',
        'sort_order',
        'assigned_to',
        'approved_by',
        'approved_at',
        'planned_start_date',
        'planned_end_date',
        'due_date',
        'duration_days',
        'is_milestone',
        'budget_amount',
        'effort_hours',
        'progress_percent',
        'status',
        'priority',
        'blocked_reason',
        'early_start',
        'early_finish',
        'late_start',
        'late_finish',
        'total_float_days',
        'is_critical',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'approved_at' => 'datetime',
            'planned_start_date' => 'date',
            'planned_end_date' => 'date',
            'due_date' => 'date',
            'duration_days' => 'integer',
            'is_milestone' => 'boolean',
            'budget_amount' => 'decimal:2',
            'effort_hours' => 'decimal:2',
            'progress_percent' => 'decimal:2',
            'early_start' => 'integer',
            'early_finish' => 'integer',
            'late_start' => 'integer',
            'late_finish' => 'integer',
            'total_float_days' => 'integer',
            'is_critical' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class)->where('is_active', true);
    }

    public function assignmentHistories(): HasMany
    {
        return $this->hasMany(TaskAssignmentHistory::class)->orderByDesc('changed_at');
    }

    public function blockers(): HasMany
    {
        return $this->hasMany(TaskBlocker::class)->latest();
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(TaskTimeLog::class)->latest('work_date');
    }

    public function predecessorLinks(): HasMany
    {
        return $this->hasMany(TaskDependency::class, 'successor_id');
    }

    public function successorLinks(): HasMany
    {
        return $this->hasMany(TaskDependency::class, 'predecessor_id');
    }

    public function effectiveWeight(string $mode = 'budget'): float
    {
        if ($mode === 'budget' && (float) $this->budget_amount > 0) {
            return (float) $this->budget_amount;
        }

        if ($mode === 'effort' && (float) $this->effort_hours > 0) {
            return (float) $this->effort_hours;
        }

        return max(1.0, (float) $this->duration_days);
    }
}
