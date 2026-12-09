<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class EmployeePolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('hr.view');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $this->canInCompany($user, 'hr.view', $employee);
    }

    public function create(User $user): bool
    {
        return $user->can('hr.manage');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $this->canInCompany($user, 'hr.manage', $employee);
    }
}
