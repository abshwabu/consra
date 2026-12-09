<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WbsItem;
use App\Policies\Concerns\ChecksTenantAndPermission;

class WbsItemPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('wbs.view');
    }

    public function view(User $user, WbsItem $item): bool
    {
        return $this->canInCompany($user, 'wbs.view', $item);
    }

    public function create(User $user): bool
    {
        return $user->can('wbs.manage');
    }

    public function update(User $user, WbsItem $item): bool
    {
        return $this->canInCompany($user, 'wbs.manage', $item);
    }

    public function delete(User $user, WbsItem $item): bool
    {
        return $this->canInCompany($user, 'wbs.manage', $item);
    }
}
