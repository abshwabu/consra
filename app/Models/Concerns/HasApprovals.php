<?php

namespace App\Models\Concerns;

use App\Models\ApprovalRequest;
use App\Models\User;
use App\Services\ApprovalService;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Auth;

trait HasApprovals
{
    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable')->latest();
    }

    public function latestApprovalRequest(): MorphOne
    {
        return $this->morphOne(ApprovalRequest::class, 'approvable')->latestOfMany();
    }

    public function submitForApproval(?User $requester = null, ?string $notes = null, ?string $workflowCode = null): ApprovalRequest
    {
        $user = $requester ?? Auth::user();

        return app(ApprovalService::class)->submit($this, $user, $notes, $workflowCode);
    }

    public function getApprovableAmount(): float
    {
        return (float) ($this->amount ?? 0);
    }

    public function getApprovableCurrency(): string
    {
        return (string) ($this->currency ?? 'ETB');
    }

    public function onApprovalSubmitted(ApprovalRequest $request): void
    {
        if (in_array('approval_status', $this->getFillable(), true)) {
            $this->update(['approval_status' => 'pending_approval']);
        }
    }

    public function onApprovalCompleted(ApprovalRequest $request): void
    {
        $updates = [];
        if (in_array('approval_status', $this->getFillable(), true)) {
            $updates['approval_status'] = 'approved';
        }
        if (in_array('approved_at', $this->getFillable(), true)) {
            $updates['approved_at'] = now();
        }
        if (! empty($updates)) {
            $this->update($updates);
        }
    }

    public function onApprovalRejected(ApprovalRequest $request): void
    {
        if (in_array('approval_status', $this->getFillable(), true)) {
            $this->update(['approval_status' => 'rejected']);
        }
    }

    public function onApprovalCancelled(ApprovalRequest $request): void
    {
        if (in_array('approval_status', $this->getFillable(), true)) {
            $this->update(['approval_status' => 'cancelled']);
        }
    }
}
