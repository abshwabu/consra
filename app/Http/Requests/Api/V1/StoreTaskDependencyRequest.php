<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreTaskDependencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'predecessor_id' => ['required', 'integer', 'exists:wbs_items,id'],
            'successor_id' => ['required', 'integer', 'exists:wbs_items,id', 'different:predecessor_id'],
            'type' => ['required', 'in:FS,SS,FF,SF'],
            'lag_days' => ['sometimes', 'integer'],
        ];
    }
}
