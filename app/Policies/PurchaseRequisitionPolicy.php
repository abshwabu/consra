<?php

namespace App\Policies;

use App\Models\PurchaseRequisition;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class PurchaseRequisitionPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('procurement.view');
    }

    public function view(User $user, PurchaseRequisition $pr): bool
    {
        return $this->canInCompany($user, 'procurement.view', $pr);
    }

    public function create(User $user): bool
    {
        return $user->can('procurement.manage');
    }
}
