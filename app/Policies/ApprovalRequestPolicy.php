<?php

namespace App\Policies;

use App\Models\ApprovalRequest;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ApprovalRequestPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('approvals.view');
    }

    public function view(User $user, ApprovalRequest $request): bool
    {
        return $this->canInCompany($user, 'approvals.view', $request);
    }

    public function act(User $user, ApprovalRequest $request): bool
    {
        return $this->canInCompany($user, 'approvals.act', $request);
    }
}
