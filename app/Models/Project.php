<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasComments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use HasComments;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'client_id',
        'project_manager_id',
        'work_calendar_id',
        'code',
        'name',
        'description',
        'type',
        'status',
        'site_location',
        'latitude',
        'longitude',
        'contract_value',
        'currency',
        'planned_start_date',
        'planned_end_date',
        'actual_start_date',
        'actual_end_date',
        'progress_percent',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'contract_value' => 'decimal:2',
            'planned_start_date' => 'date',
            'planned_end_date' => 'date',
            'actual_start_date' => 'date',
            'actual_end_date' => 'date',
            'progress_percent' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    public function workCalendar(): BelongsTo
    {
        return $this->belongsTo(WorkCalendar::class, 'work_calendar_id');
    }

    public function effectiveCalendar(): WorkCalendar
    {
        return $this->workCalendar?->loadMissing('holidays')
            ?? WorkCalendar::query()->where('is_default', true)->with('holidays')->first()
            ?? WorkCalendar::defaultFallback();
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->using(ProjectMember::class)
            ->withPivot(['project_role', 'allocation_percent', 'joined_at', 'left_at'])
            ->withTimestamps();
    }

    public function wbsItems(): HasMany
    {
        return $this->hasMany(WbsItem::class)->orderBy('sort_order');
    }

    public function rootWbsItems(): HasMany
    {
        return $this->hasMany(WbsItem::class)->whereNull('parent_id')->orderBy('sort_order');
    }

    public function dependencies(): HasMany
    {
        return $this->hasMany(TaskDependency::class);
    }

    public function baselines(): HasMany
    {
        return $this->hasMany(ScheduleBaseline::class)->latest('captured_at');
    }
}
