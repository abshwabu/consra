<?php

namespace App\Policies;

use App\Models\BudgetChangeRequest;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class BudgetChangeRequestPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('budgets.view');
    }

    public function view(User $user, BudgetChangeRequest $changeRequest): bool
    {
        return $this->canInCompany($user, 'budgets.view', $changeRequest);
    }

    public function create(User $user): bool
    {
        return $user->can('budgets.manage');
    }

    public function update(User $user, BudgetChangeRequest $changeRequest): bool
    {
        return $this->canInCompany($user, 'budgets.manage', $changeRequest);
    }
}
