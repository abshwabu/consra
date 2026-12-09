<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DummyExpense */
class DummyExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'reference_number' => $this->reference_number,
            'title' => $this->title,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'expense_date' => $this->expense_date?->formatDual(),
            'approval_status' => $this->approval_status,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'requester' => $this->whenLoaded('requester', fn () => [
                'id' => $this->requester->id,
                'name' => $this->requester->name,
            ]),
            'latest_approval_request' => new ApprovalRequestResource($this->whenLoaded('latestApprovalRequest')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
