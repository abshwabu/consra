<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ScheduleBaseline */
class ScheduleBaselineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'name' => $this->name,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'captured_at' => $this->captured_at?->toIso8601String(),
            'captured_at_dual' => $this->captured_at?->formatDual(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'wbs_item_id' => $item->wbs_item_id,
                'planned_start_date' => $item->planned_start_date?->toDateString(),
                'planned_end_date' => $item->planned_end_date?->toDateString(),
                'duration_days' => $item->duration_days,
                'budget_amount' => (float) $item->budget_amount,
                'progress_percent' => (float) $item->progress_percent,
            ])),
        ];
    }
}
