<?php

namespace App\Policies;

use App\Models\Equipment;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class EquipmentPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('fleet.view');
    }

    public function view(User $user, Equipment $equipment): bool
    {
        return $this->canInCompany($user, 'fleet.view', $equipment);
    }

    public function create(User $user): bool
    {
        return $user->can('fleet.manage');
    }

    public function update(User $user, Equipment $equipment): bool
    {
        return $this->canInCompany($user, 'fleet.manage', $equipment);
    }
}
