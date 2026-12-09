<?php

namespace App\Support\Tenancy;

use App\Models\Company;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

class TenantContext
{
    private ?int $companyId = null;

    private ?Company $company = null;

    private bool $bypassed = false;

    public function setCompanyId(?int $companyId): void
    {
        $this->companyId = $companyId;
        $this->company = null;

        if ($companyId !== null && app()->bound(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($companyId);
            if (Auth::hasUser() && method_exists(Auth::user(), 'unsetRelation')) {
                Auth::user()->unsetRelation('roles');
                Auth::user()->unsetRelation('permissions');
            }
        }
    }

    public function setCompany(?Company $company): void
    {
        $this->company = $company;
        $this->companyId = $company?->id;

        if ($this->companyId !== null && app()->bound(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($this->companyId);
        }
    }

    public function getCompanyId(): ?int
    {
        if ($this->bypassed) {
            return null;
        }

        if ($this->companyId !== null) {
            return $this->companyId;
        }

        if (Auth::check()) {
            $user = Auth::user();
            if ($user && $user->company_id) {
                $this->setCompanyId((int) $user->company_id);

                return $this->companyId;
            }
        }

        return null;
    }

    public function getCompany(): ?Company
    {
        $companyId = $this->getCompanyId();
        if ($companyId === null) {
            return null;
        }

        if ($this->company === null || $this->company->id !== $companyId) {
            $this->company = Company::query()->find($companyId);
        }

        return $this->company;
    }

    public function isBypassed(): bool
    {
        return $this->bypassed;
    }

    /**
     * Execute a callback within a specific company context.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(?int $companyId, callable $callback): mixed
    {
        $previousId = $this->companyId;
        $previousCompany = $this->company;
        $previousBypassed = $this->bypassed;

        $this->bypassed = false;
        $this->setCompanyId($companyId);

        try {
            return $callback();
        } finally {
            $this->bypassed = $previousBypassed;
            $this->companyId = $previousId;
            $this->company = $previousCompany;

            if ($previousId !== null && app()->bound(PermissionRegistrar::class)) {
                app(PermissionRegistrar::class)->setPermissionsTeamId($previousId);
            }
        }
    }

    /**
     * Execute a callback without tenant scoping.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withoutTenancy(callable $callback): mixed
    {
        $previousBypassed = $this->bypassed;
        $this->bypassed = true;

        try {
            return $callback();
        } finally {
            $this->bypassed = $previousBypassed;
        }
    }

    public function clear(): void
    {
        $this->companyId = null;
        $this->company = null;
        $this->bypassed = false;
    }
}
