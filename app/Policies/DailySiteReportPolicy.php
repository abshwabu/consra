<?php

namespace App\Policies;

use App\Models\DailySiteReport;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class DailySiteReportPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('site_ops.view');
    }

    public function view(User $user, DailySiteReport $report): bool
    {
        return $this->canInCompany($user, 'site_ops.view', $report);
    }

    public function create(User $user): bool
    {
        return $user->can('site_ops.manage');
    }
}
