<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ReorderWbsItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:wbs_items,id'],
            'items.*.parent_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'items.*.sort_order' => ['required', 'integer', 'min:0'],
        ];
    }
}
