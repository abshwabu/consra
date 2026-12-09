<?php

namespace App\Policies;

use App\Models\CompanySetting;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class CompanySettingPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('settings.view');
    }

    public function view(User $user, CompanySetting $setting): bool
    {
        return $this->canInCompany($user, 'settings.view', $setting);
    }

    public function update(User $user, CompanySetting $setting): bool
    {
        return $this->canInCompany($user, 'settings.update', $setting);
    }
}
