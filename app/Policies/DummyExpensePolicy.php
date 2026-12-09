<?php

namespace App\Policies;

use App\Models\DummyExpense;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class DummyExpensePolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('expenses.view');
    }

    public function view(User $user, DummyExpense $expense): bool
    {
        return $this->canInCompany($user, 'expenses.view', $expense);
    }

    public function create(User $user): bool
    {
        return $user->can('expenses.create');
    }

    public function update(User $user, DummyExpense $expense): bool
    {
        return $this->canInCompany($user, 'expenses.update', $expense);
    }

    public function delete(User $user, DummyExpense $expense): bool
    {
        return $this->canInCompany($user, 'expenses.delete', $expense);
    }
}
