<?php

namespace App\Policies;

use App\Models\ApprovalWorkflow;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ApprovalWorkflowPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('approvals.view');
    }

    public function view(User $user, ApprovalWorkflow $workflow): bool
    {
        return $this->canInCompany($user, 'approvals.view', $workflow);
    }

    public function create(User $user): bool
    {
        return $user->can('approvals.manage');
    }

    public function update(User $user, ApprovalWorkflow $workflow): bool
    {
        return $this->canInCompany($user, 'approvals.manage', $workflow);
    }

    public function delete(User $user, ApprovalWorkflow $workflow): bool
    {
        return $this->canInCompany($user, 'approvals.manage', $workflow);
    }
}
