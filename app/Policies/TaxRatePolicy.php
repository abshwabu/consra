<?php

namespace App\Policies;

use App\Models\TaxRate;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class TaxRatePolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('settings.view');
    }

    public function view(User $user, TaxRate $taxRate): bool
    {
        return $this->canInCompany($user, 'settings.view', $taxRate);
    }

    public function create(User $user): bool
    {
        return $user->can('settings.update');
    }

    public function update(User $user, TaxRate $taxRate): bool
    {
        return $this->canInCompany($user, 'settings.update', $taxRate);
    }

    public function delete(User $user, TaxRate $taxRate): bool
    {
        return $this->canInCompany($user, 'settings.update', $taxRate);
    }
}
