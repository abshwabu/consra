<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class PurchaseOrderPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('procurement.view');
    }

    public function view(User $user, PurchaseOrder $po): bool
    {
        return $this->canInCompany($user, 'procurement.view', $po);
    }

    public function create(User $user): bool
    {
        return $user->can('procurement.manage');
    }

    public function update(User $user, PurchaseOrder $po): bool
    {
        return $this->canInCompany($user, 'procurement.manage', $po);
    }
}
