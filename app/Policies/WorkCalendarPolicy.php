<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkCalendar;
use App\Policies\Concerns\ChecksTenantAndPermission;

class WorkCalendarPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('projects.view');
    }

    public function view(User $user, WorkCalendar $calendar): bool
    {
        return $this->canInCompany($user, 'projects.view', $calendar);
    }

    public function create(User $user): bool
    {
        return $user->can('settings.update');
    }

    public function update(User $user, WorkCalendar $calendar): bool
    {
        return $this->canInCompany($user, 'settings.update', $calendar);
    }

    public function delete(User $user, WorkCalendar $calendar): bool
    {
        return $this->canInCompany($user, 'settings.update', $calendar);
    }
}
