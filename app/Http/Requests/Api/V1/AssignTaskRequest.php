<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class AssignTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'assignee_kind' => ['required', 'in:user,subcontractor,crew'],
            'assignee_id' => ['required', 'integer'],
            'raci_role' => ['required', 'in:R,A,C,I'],
            'allocated_hours' => ['sometimes', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
