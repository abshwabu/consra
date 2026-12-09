<?php

namespace App\Policies;

use App\Models\ScheduleBaseline;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ScheduleBaselinePolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('wbs.view');
    }

    public function view(User $user, ScheduleBaseline $baseline): bool
    {
        return $this->canInCompany($user, 'wbs.view', $baseline);
    }

    public function create(User $user): bool
    {
        return $user->can('wbs.manage');
    }
}
