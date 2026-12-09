<?php

namespace App\Policies;

use App\Models\BoqItem;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class BoqItemPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('budgets.view');
    }

    public function view(User $user, BoqItem $boqItem): bool
    {
        return $this->canInCompany($user, 'budgets.view', $boqItem);
    }

    public function create(User $user): bool
    {
        return $user->can('budgets.manage');
    }

    public function update(User $user, BoqItem $boqItem): bool
    {
        return $this->canInCompany($user, 'budgets.manage', $boqItem);
    }

    public function delete(User $user, BoqItem $boqItem): bool
    {
        return $this->canInCompany($user, 'budgets.manage', $boqItem);
    }
}
