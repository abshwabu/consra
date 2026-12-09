<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class AccountPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('finance.view');
    }

    public function view(User $user, Account $account): bool
    {
        return $this->canInCompany($user, 'finance.view', $account);
    }

    public function create(User $user): bool
    {
        return $user->can('finance.manage');
    }

    public function update(User $user, Account $account): bool
    {
        return $this->canInCompany($user, 'finance.manage', $account);
    }
}
