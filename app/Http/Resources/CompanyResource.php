<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Company */
class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'code' => $this->code,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'tin_number' => $this->tin_number,
            'vat_registration_number' => $this->vat_registration_number,
            'is_active' => $this->is_active,
            'setting' => new CompanySettingResource($this->whenLoaded('setting')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
