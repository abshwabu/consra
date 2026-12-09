<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WorkCalendar extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'working_days',
        'hours_per_day',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'working_days' => 'array',
            'hours_per_day' => 'decimal:2',
            'is_default' => 'boolean',
        ];
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(WorkCalendarHoliday::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function isWorkingDay(DateTimeInterface $date): bool
    {
        $carbon = CarbonImmutable::instance($date)->startOfDay();
        $workingDays = $this->working_days ?: [1, 2, 3, 4, 5];

        if (! in_array($carbon->dayOfWeekIso, array_map('intval', $workingDays), true)) {
            return false;
        }

        $holidays = $this->relationLoaded('holidays')
            ? $this->holidays
            : $this->holidays()->get();

        foreach ($holidays as $holiday) {
            if ($holiday->is_recurring) {
                if ($holiday->date->format('m-d') === $carbon->format('m-d')) {
                    return false;
                }
            } elseif ($holiday->date->toDateString() === $carbon->toDateString()) {
                return false;
            }
        }

        return true;
    }

    public function nextWorkingDay(DateTimeInterface $date): CarbonImmutable
    {
        $current = CarbonImmutable::instance($date)->startOfDay();
        $guard = 0;

        while (! $this->isWorkingDay($current) && $guard < 366) {
            $current = $current->addDay();
            $guard++;
        }

        return $current;
    }

    public function previousWorkingDay(DateTimeInterface $date): CarbonImmutable
    {
        $current = CarbonImmutable::instance($date)->startOfDay();
        $guard = 0;

        while (! $this->isWorkingDay($current) && $guard < 366) {
            $current = $current->subDay();
            $guard++;
        }

        return $current;
    }

    /**
     * Shift a date by N working days (positive or negative).
     */
    public function addWorkingDays(DateTimeInterface $date, int $workingDays): CarbonImmutable
    {
        $current = CarbonImmutable::instance($date)->startOfDay();

        if ($workingDays === 0) {
            return $this->nextWorkingDay($current);
        }

        $step = $workingDays > 0 ? 1 : -1;
        $remaining = abs($workingDays);
        $guard = 0;

        while ($remaining > 0 && $guard < 3650) {
            $current = $current->addDays($step);
            if ($this->isWorkingDay($current)) {
                $remaining--;
            }
            $guard++;
        }

        return $current;
    }

    /**
     * Compute end date given a start date and duration in working days.
     * Duration 1 ends on start date; duration 0 (milestone) ends on start date.
     */
    public function calculateEndDate(DateTimeInterface $startDate, int $durationDays): CarbonImmutable
    {
        $start = $this->nextWorkingDay($startDate);

        if ($durationDays <= 1) {
            return $start;
        }

        return $this->addWorkingDays($start, $durationDays - 1);
    }

    /**
     * Compute start date given an end date and duration in working days.
     */
    public function calculateStartDate(DateTimeInterface $endDate, int $durationDays): CarbonImmutable
    {
        $end = $this->previousWorkingDay($endDate);

        if ($durationDays <= 1) {
            return $end;
        }

        return $this->addWorkingDays($end, -($durationDays - 1));
    }

    /**
     * Count working days from $start to $end inclusive (0 if $end < $start).
     */
    public function workingDaysBetween(DateTimeInterface $start, DateTimeInterface $end): int
    {
        $s = CarbonImmutable::instance($start)->startOfDay();
        $e = CarbonImmutable::instance($end)->startOfDay();

        if ($e->lt($s)) {
            return 0;
        }

        $count = 0;
        $cursor = $s;
        while ($cursor->lte($e)) {
            if ($this->isWorkingDay($cursor)) {
                $count++;
            }
            $cursor = $cursor->addDay();
        }

        return $count;
    }

    public static function defaultFallback(): self
    {
        return new self([
            'name' => 'Default Mon-Sat',
            'working_days' => [1, 2, 3, 4, 5, 6],
            'hours_per_day' => 8.00,
        ]);
    }
}
