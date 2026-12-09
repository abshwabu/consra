<?php

namespace App\Policies;

use App\Models\Crew;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class CrewPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('projects.view');
    }

    public function view(User $user, Crew $crew): bool
    {
        return $this->canInCompany($user, 'projects.view', $crew);
    }

    public function create(User $user): bool
    {
        return $user->can('projects.update');
    }

    public function update(User $user, Crew $crew): bool
    {
        return $this->canInCompany($user, 'projects.update', $crew);
    }

    public function delete(User $user, Crew $crew): bool
    {
        return $this->canInCompany($user, 'projects.delete', $crew);
    }
}
