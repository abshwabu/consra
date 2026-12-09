<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\TaxRate */
class TaxRateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'name' => $this->name,
            'code' => $this->code,
            'rate' => (float) $this->rate,
            'type' => $this->type,
            'is_compound' => $this->is_compound,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'description' => $this->description,
        ];
    }
}
