<?php

namespace App\Policies;

use App\Models\ProjectBudget;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ProjectBudgetPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('budgets.view');
    }

    public function view(User $user, ProjectBudget $budget): bool
    {
        return $this->canInCompany($user, 'budgets.view', $budget);
    }

    public function create(User $user): bool
    {
        return $user->can('budgets.manage');
    }

    public function update(User $user, ProjectBudget $budget): bool
    {
        return $this->canInCompany($user, 'budgets.manage', $budget);
    }
}
