<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warehouse;
use App\Policies\Concerns\ChecksTenantAndPermission;

class WarehousePolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('inventory.view');
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $this->canInCompany($user, 'inventory.view', $warehouse);
    }

    public function create(User $user): bool
    {
        return $user->can('inventory.manage');
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $this->canInCompany($user, 'inventory.manage', $warehouse);
    }
}
