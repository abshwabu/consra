<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CompanySetting */
class CompanySettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fy = $this->fiscalYearWindow();

        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'default_currency' => $this->default_currency,
            'supported_currencies' => $this->supported_currencies,
            'fiscal_year_start_month' => $this->fiscal_year_start_month,
            'fiscal_year_start_day' => $this->fiscal_year_start_day,
            'current_fiscal_year' => [
                'label' => $fy['label'],
                'start' => $fy['start']->formatDual(),
                'end' => $fy['end']->formatDual(),
            ],
            'calendar_display' => $this->calendar_display,
            'date_format' => $this->date_format,
            'timezone' => $this->timezone,
            'approval_require_notes_on_reject' => $this->approval_require_notes_on_reject,
        ];
    }
}
