<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProjectBudget */
class ProjectBudgetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'version' => $this->version,
            'name' => $this->name,
            'status' => $this->status,
            'is_current' => $this->is_current,
            'total_budget' => (float) $this->total_budget,
            'contingency_amount' => (float) $this->contingency_amount,
            'reserve_amount' => (float) $this->reserve_amount,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line) => [
                'id' => $line->id,
                'wbs_item_id' => $line->wbs_item_id,
                'cost_code_id' => $line->cost_code_id,
                'line_type' => $line->line_type,
                'description' => $line->description,
                'budget_amount' => (float) $line->budget_amount,
                'committed_amount' => (float) $line->committed_amount,
                'actual_amount' => (float) $line->actual_amount,
                'forecast_to_complete' => (float) $line->forecast_to_complete,
                'utilization_percent' => $line->utilizationPercent(),
                'last_alert_level' => $line->last_alert_level,
            ])),
        ];
    }
}
