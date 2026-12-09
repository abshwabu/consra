<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\WorkCalendar */
class WorkCalendarResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'name' => $this->name,
            'working_days' => $this->working_days,
            'hours_per_day' => (float) $this->hours_per_day,
            'is_default' => $this->is_default,
            'holidays' => $this->whenLoaded('holidays', fn () => $this->holidays->map(fn ($h) => [
                'id' => $h->id,
                'date' => $h->date?->toDateString(),
                'name' => $h->name,
                'is_recurring' => $h->is_recurring,
            ])),
        ];
    }
}
