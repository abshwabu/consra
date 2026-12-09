<?php

namespace App\Contracts;

use App\Models\ApprovalRequest;

interface Approvable
{
    public function getApprovableAmount(): float;

    public function getApprovableCurrency(): string;

    public function onApprovalSubmitted(ApprovalRequest $request): void;

    public function onApprovalCompleted(ApprovalRequest $request): void;

    public function onApprovalRejected(ApprovalRequest $request): void;

    public function onApprovalCancelled(ApprovalRequest $request): void;
}
