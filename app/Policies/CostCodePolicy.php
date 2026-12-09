<?php

namespace App\Policies;

use App\Models\CostCode;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class CostCodePolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('budgets.view');
    }

    public function view(User $user, CostCode $costCode): bool
    {
        return $this->canInCompany($user, 'budgets.view', $costCode);
    }

    public function create(User $user): bool
    {
        return $user->can('budgets.manage');
    }

    public function update(User $user, CostCode $costCode): bool
    {
        return $this->canInCompany($user, 'budgets.manage', $costCode);
    }

    public function delete(User $user, CostCode $costCode): bool
    {
        return $this->canInCompany($user, 'budgets.manage', $costCode);
    }
}
