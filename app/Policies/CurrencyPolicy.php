<?php

namespace App\Policies;

use App\Models\Currency;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class CurrencyPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('settings.view');
    }

    public function view(User $user, Currency $currency): bool
    {
        return $this->canInCompany($user, 'settings.view', $currency);
    }

    public function create(User $user): bool
    {
        return $user->can('settings.update');
    }

    public function update(User $user, Currency $currency): bool
    {
        return $this->canInCompany($user, 'settings.update', $currency);
    }

    public function delete(User $user, Currency $currency): bool
    {
        return $this->canInCompany($user, 'settings.update', $currency);
    }
}
