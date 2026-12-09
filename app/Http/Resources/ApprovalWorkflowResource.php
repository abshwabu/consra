<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ApprovalWorkflow */
class ApprovalWorkflowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'name' => $this->name,
            'code' => $this->code,
            'approvable_type' => class_basename($this->approvable_type),
            'description' => $this->description,
            'is_active' => $this->is_active,
            'steps' => $this->whenLoaded('steps', fn () => $this->steps->map(fn ($step) => [
                'id' => $step->id,
                'step_order' => $step->step_order,
                'name' => $step->name,
                'role_name' => $step->role_name,
                'min_amount' => $step->min_amount !== null ? (float) $step->min_amount : null,
                'max_amount' => $step->max_amount !== null ? (float) $step->max_amount : null,
                'is_required' => $step->is_required,
                'allow_self_approval' => $step->allow_self_approval,
            ])),
        ];
    }
}
