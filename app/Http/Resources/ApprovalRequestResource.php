<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ApprovalRequest */
class ApprovalRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'workflow_id' => $this->workflow_id,
            'approvable_type' => class_basename($this->approvable_type),
            'approvable_id' => $this->approvable_id,
            'status' => $this->status,
            'current_step_order' => $this->current_step_order,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'notes' => $this->notes,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'submitted_at_dual' => $this->submitted_at?->formatDual(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'requester' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester->id,
                'name' => $this->requester->name,
            ]),
            'actions' => $this->whenLoaded('actions', fn () => $this->actions->map(fn ($action) => [
                'id' => $action->id,
                'step_order' => $action->step_order,
                'action' => $action->action,
                'comment' => $action->comment,
                'actor_id' => $action->actor_id,
                'acted_at' => $action->acted_at?->toIso8601String(),
            ])),
        ];
    }
}
