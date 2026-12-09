<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorBill;
use App\Policies\Concerns\ChecksTenantAndPermission;

class VendorBillPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('finance.view');
    }

    public function view(User $user, VendorBill $bill): bool
    {
        return $this->canInCompany($user, 'finance.view', $bill);
    }

    public function create(User $user): bool
    {
        return $user->can('finance.manage');
    }

    public function update(User $user, VendorBill $bill): bool
    {
        return $this->canInCompany($user, 'finance.manage', $bill);
    }
}
