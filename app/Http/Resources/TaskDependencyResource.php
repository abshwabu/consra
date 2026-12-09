<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\TaskDependency */
class TaskDependencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'predecessor_id' => $this->predecessor_id,
            'successor_id' => $this->successor_id,
            'type' => $this->type,
            'lag_days' => $this->lag_days,
        ];
    }
}
