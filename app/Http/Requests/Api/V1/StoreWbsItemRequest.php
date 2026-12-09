<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreWbsItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'node_type' => ['required', 'in:phase,work_package,task,milestone'],
            'code' => ['nullable', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'planned_start_date' => ['nullable', 'date'],
            'planned_end_date' => ['nullable', 'date'],
            'duration_days' => ['sometimes', 'integer', 'min:0'],
            'is_milestone' => ['sometimes', 'boolean'],
            'budget_amount' => ['sometimes', 'numeric', 'min:0'],
            'effort_hours' => ['sometimes', 'numeric', 'min:0'],
            'progress_percent' => ['sometimes', 'numeric', 'between:0,100'],
            'status' => ['sometimes', 'in:not_started,in_progress,completed,on_hold,cancelled'],
        ];
    }
}
