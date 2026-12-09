<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ProjectPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('projects.view');
    }

    public function view(User $user, Project $project): bool
    {
        return $this->canInCompany($user, 'projects.view', $project);
    }

    public function create(User $user): bool
    {
        return $user->can('projects.create');
    }

    public function update(User $user, Project $project): bool
    {
        return $this->canInCompany($user, 'projects.update', $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->canInCompany($user, 'projects.delete', $project);
    }
}
