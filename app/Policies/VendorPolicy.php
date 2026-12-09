<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;
use App\Policies\Concerns\ChecksTenantAndPermission;

class VendorPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('procurement.view');
    }

    public function view(User $user, Vendor $vendor): bool
    {
        return $this->canInCompany($user, 'procurement.view', $vendor);
    }

    public function create(User $user): bool
    {
        return $user->can('procurement.manage');
    }

    public function update(User $user, Vendor $vendor): bool
    {
        return $this->canInCompany($user, 'procurement.manage', $vendor);
    }
}
