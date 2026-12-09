<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleWbsItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'planned_start_date' => ['required', 'date'],
            'duration_days' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
