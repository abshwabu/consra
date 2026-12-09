<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ReassignTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'raci_role' => ['required', 'in:R,A,C,I'],
            'from_assignee_kind' => ['nullable', 'in:user,subcontractor,crew'],
            'from_assignee_id' => ['nullable', 'integer'],
            'to_assignee_kind' => ['required', 'in:user,subcontractor,crew'],
            'to_assignee_id' => ['required', 'integer'],
            'allocated_hours' => ['sometimes', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
