<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanySetting extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'default_currency',
        'supported_currencies',
        'fiscal_year_start_month',
        'fiscal_year_start_day',
        'calendar_display',
        'date_format',
        'timezone',
        'approval_require_notes_on_reject',
        'extra',
    ];

    protected function casts(): array
    {
        return [
            'supported_currencies' => 'array',
            'fiscal_year_start_month' => 'integer',
            'fiscal_year_start_day' => 'integer',
            'approval_require_notes_on_reject' => 'boolean',
            'extra' => 'array',
        ];
    }

    /**
     * Compute the fiscal year start and end dates for a given reference date.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, label: string}
     */
    public function fiscalYearWindow(?CarbonImmutable $referenceDate = null): array
    {
        $date = $referenceDate ?? CarbonImmutable::now($this->timezone ?: 'Africa/Addis_Ababa');
        $startThisYear = CarbonImmutable::createFromDate(
            $date->year,
            $this->fiscal_year_start_month ?: 7,
            $this->fiscal_year_start_day ?: 8,
        )->startOfDay();

        $start = $date->lt($startThisYear) ? $startThisYear->subYear() : $startThisYear;
        $end = $start->addYear()->subDay()->endOfDay();

        return [
            'start' => $start,
            'end' => $end,
            'label' => sprintf('FY %d/%d', $start->year, $end->year),
        ];
    }
}
