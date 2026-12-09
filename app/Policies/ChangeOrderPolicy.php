<?php

namespace App\Policies;

use App\Models\ChangeOrder;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ChangeOrderPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('site_ops.view');
    }

    public function view(User $user, ChangeOrder $changeOrder): bool
    {
        return $this->canInCompany($user, 'site_ops.view', $changeOrder);
    }

    public function create(User $user): bool
    {
        return $user->can('site_ops.manage');
    }

    public function update(User $user, ChangeOrder $changeOrder): bool
    {
        return $this->canInCompany($user, 'site_ops.manage', $changeOrder);
    }
}
