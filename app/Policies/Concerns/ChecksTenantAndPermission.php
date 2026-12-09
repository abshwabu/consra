<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

trait ChecksTenantAndPermission
{
    protected function sameCompany(User $user, Model $model): bool
    {
        $modelCompanyId = $model->getAttribute('company_id');

        if ($modelCompanyId === null) {
            return false;
        }

        if ((int) $user->company_id === (int) $modelCompanyId) {
            return true;
        }

        return $user->companies()->where('companies.id', $modelCompanyId)->exists();
    }

    protected function canInCompany(User $user, string $permission, ?Model $model = null): bool
    {
        if ($model !== null && ! $this->sameCompany($user, $model)) {
            return false;
        }

        return $user->can($permission);
    }
}
