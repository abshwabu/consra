<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WbsItem */
class WbsItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'project_id' => $this->project_id,
            'parent_id' => $this->parent_id,
            'node_type' => $this->node_type,
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->description,
            'sort_order' => $this->sort_order,
            'assigned_to' => $this->assigned_to,
            'planned_start_date' => $this->planned_start_date?->toDateString(),
            'planned_end_date' => $this->planned_end_date?->toDateString(),
            'planned_start_dual' => $this->planned_start_date?->formatDual(),
            'planned_end_dual' => $this->planned_end_date?->formatDual(),
            'duration_days' => $this->duration_days,
            'is_milestone' => $this->is_milestone,
            'budget_amount' => (float) $this->budget_amount,
            'effort_hours' => (float) $this->effort_hours,
            'progress_percent' => (float) $this->progress_percent,
            'status' => $this->status,
            'early_start' => $this->early_start,
            'early_finish' => $this->early_finish,
            'late_start' => $this->late_start,
            'late_finish' => $this->late_finish,
            'total_float_days' => $this->total_float_days,
            'is_critical' => $this->is_critical,
        ];
    }
}
