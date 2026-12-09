<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ItemPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('inventory.view');
    }

    public function view(User $user, Item $item): bool
    {
        return $this->canInCompany($user, 'inventory.view', $item);
    }

    public function create(User $user): bool
    {
        return $user->can('inventory.manage');
    }

    public function update(User $user, Item $item): bool
    {
        return $this->canInCompany($user, 'inventory.manage', $item);
    }
}
