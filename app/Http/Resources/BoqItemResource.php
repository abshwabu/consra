<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\BoqItem */
class BoqItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'wbs_item_id' => $this->wbs_item_id,
            'cost_code_id' => $this->cost_code_id,
            'item_code' => $this->item_code,
            'description' => $this->description,
            'unit' => $this->unit,
            'quantity' => (float) $this->quantity,
            'unit_rate' => (float) $this->unit_rate,
            'markup_percent' => (float) $this->markup_percent,
            'base_amount' => (float) $this->base_amount,
            'total_amount' => (float) $this->total_amount,
        ];
    }
}
