<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Currency */
class CurrencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'code' => $this->code,
            'name' => $this->name,
            'symbol' => $this->symbol,
            'exchange_rate_to_base' => (float) $this->exchange_rate_to_base,
            'decimal_places' => $this->decimal_places,
            'is_base' => $this->is_base,
            'is_active' => $this->is_active,
        ];
    }
}
