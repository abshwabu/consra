<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Project */
class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'type' => $this->type,
            'status' => $this->status,
            'site_location' => $this->site_location,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'contract_value' => (float) $this->contract_value,
            'currency' => $this->currency,
            'planned_start_date' => $this->planned_start_date?->formatDual(),
            'planned_end_date' => $this->planned_end_date?->formatDual(),
            'progress_percent' => (float) $this->progress_percent,
            'client' => new ClientResource($this->whenLoaded('client')),
            'project_manager' => $this->whenLoaded('projectManager', fn () => [
                'id' => $this->projectManager->id,
                'name' => $this->projectManager->name,
            ]),
            'members' => $this->whenLoaded('members', fn () => $this->members->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'project_role' => $m->pivot->project_role,
                'allocation_percent' => $m->pivot->allocation_percent,
            ])),
        ];
    }
}
