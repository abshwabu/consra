<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\TaskTimeLog */
class TaskTimeLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'wbs_item_id' => $this->wbs_item_id,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'work_date' => $this->work_date?->toDateString(),
            'work_date_dual' => $this->work_date?->formatDual(),
            'hours_logged' => (float) $this->hours_logged,
            'progress_percent_after' => $this->progress_percent_after !== null ? (float) $this->progress_percent_after : null,
            'notes' => $this->notes,
            'attachments' => AttachmentResource::collection($this->whenLoaded('attachments')),
        ];
    }
}
