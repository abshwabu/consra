<?php

namespace App\Policies;

use App\Models\Subcontractor;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class SubcontractorPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('projects.view');
    }

    public function view(User $user, Subcontractor $subcontractor): bool
    {
        return $this->canInCompany($user, 'projects.view', $subcontractor);
    }

    public function create(User $user): bool
    {
        return $user->can('projects.update');
    }

    public function update(User $user, Subcontractor $subcontractor): bool
    {
        return $this->canInCompany($user, 'projects.update', $subcontractor);
    }

    public function delete(User $user, Subcontractor $subcontractor): bool
    {
        return $this->canInCompany($user, 'projects.delete', $subcontractor);
    }
}
