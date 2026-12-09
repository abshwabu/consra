<?php

namespace App\Policies;

use App\Models\PayrollRun;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class PayrollRunPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('hr.view') || $user->can('finance.view');
    }

    public function view(User $user, PayrollRun $run): bool
    {
        return $this->sameCompany($user, $run) && ($user->can('hr.view') || $user->can('finance.view'));
    }

    public function create(User $user): bool
    {
        return $user->can('hr.manage') || $user->can('finance.manage');
    }
}
