<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'default_currency' => ['sometimes', 'string', 'size:3'],
            'supported_currencies' => ['sometimes', 'array'],
            'supported_currencies.*' => ['string', 'size:3'],
            'fiscal_year_start_month' => ['sometimes', 'integer', 'between:1,12'],
            'fiscal_year_start_day' => ['sometimes', 'integer', 'between:1,31'],
            'calendar_display' => ['sometimes', 'in:gregorian,ethiopian,both'],
            'date_format' => ['sometimes', 'string', 'max:32'],
            'timezone' => ['sometimes', 'timezone'],
            'approval_require_notes_on_reject' => ['sometimes', 'boolean'],
        ];
    }
}
