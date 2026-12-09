<?php

namespace App\Policies;

use App\Models\Subcontract;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class SubcontractPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('procurement.view');
    }

    public function view(User $user, Subcontract $subcontract): bool
    {
        return $this->canInCompany($user, 'procurement.view', $subcontract);
    }

    public function create(User $user): bool
    {
        return $user->can('procurement.manage');
    }
}
