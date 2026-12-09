<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public const ROLES = [
        'Owner',
        'Project Manager',
        'Site Engineer',
        'Foreman',
        'Quantity Surveyor',
        'Accountant',
        'Procurement Officer',
        'Storekeeper',
        'HR',
        'Client',
    ];

    public const PERMISSIONS = [
        'company.view',
        'company.update',
        'settings.view',
        'settings.update',
        'users.view',
        'users.create',
        'users.update',
        'users.delete',
        'audit_logs.view',
        'attachments.view',
        'attachments.create',
        'attachments.delete',
        'comments.view',
        'comments.create',
        'comments.delete',
        'approvals.view',
        'approvals.manage',
        'approvals.act',
        'expenses.view',
        'expenses.create',
        'expenses.update',
        'expenses.delete',
        'clients.view',
        'clients.create',
        'clients.update',
        'clients.delete',
        'projects.view',
        'projects.create',
        'projects.update',
        'projects.delete',
        'wbs.view',
        'wbs.manage',
        'budgets.view',
        'budgets.manage',
        'finance.view',
        'finance.manage',
        'procurement.view',
        'procurement.manage',
        'inventory.view',
        'inventory.manage',
        'fleet.view',
        'fleet.manage',
        'hr.view',
        'hr.manage',
        'site_ops.view',
        'site_ops.manage',
        'documents.view',
        'documents.manage',
    ];

    public function run(): void
    {
        $this->seedPermissions();

        Company::query()->each(function (Company $company): void {
            $this->seedForCompany($company);
        });
    }

    public function seedPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    public function seedForCompany(Company $company): void
    {
        $this->seedPermissions();

        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($company->id);

        try {
            $rolePermissions = [
                'Owner' => self::PERMISSIONS,
                'Project Manager' => [
                    'company.view', 'settings.view', 'users.view', 'audit_logs.view',
                    'attachments.view', 'attachments.create', 'attachments.delete',
                    'comments.view', 'comments.create',
                    'approvals.view', 'approvals.act',
                    'expenses.view', 'expenses.create', 'expenses.update',
                    'clients.view', 'clients.create', 'clients.update',
                    'projects.view', 'projects.create', 'projects.update',
                    'wbs.view', 'wbs.manage',
                    'budgets.view', 'budgets.manage',
                    'procurement.view', 'procurement.manage',
                    'fleet.view', 'fleet.manage',
                    'site_ops.view', 'site_ops.manage',
                    'documents.view', 'documents.manage',
                ],
                'Site Engineer' => [
                    'company.view', 'attachments.view', 'attachments.create',
                    'comments.view', 'comments.create',
                    'approvals.view', 'expenses.view', 'expenses.create',
                    'projects.view', 'wbs.view', 'wbs.manage',
                    'site_ops.view', 'site_ops.manage',
                    'documents.view', 'documents.manage',
                ],
                'Foreman' => [
                    'company.view', 'attachments.view', 'attachments.create',
                    'comments.view', 'comments.create',
                    'expenses.view', 'expenses.create',
                ],
                'Quantity Surveyor' => [
                    'company.view', 'attachments.view', 'attachments.create',
                    'comments.view', 'comments.create',
                    'approvals.view', 'approvals.act',
                    'expenses.view', 'expenses.create', 'expenses.update',
                    'clients.view', 'projects.view', 'wbs.view', 'wbs.manage',
                    'budgets.view', 'budgets.manage',
                ],
                'Accountant' => [
                    'company.view', 'settings.view', 'audit_logs.view',
                    'attachments.view', 'attachments.create',
                    'comments.view', 'comments.create',
                    'approvals.view', 'approvals.act',
                    'expenses.view', 'expenses.create', 'expenses.update',
                    'budgets.view', 'budgets.manage',
                    'finance.view', 'finance.manage',
                ],
                'Procurement Officer' => [
                    'company.view', 'attachments.view', 'attachments.create',
                    'comments.view', 'comments.create',
                    'approvals.view', 'approvals.act',
                    'expenses.view', 'expenses.create', 'expenses.update',
                    'procurement.view', 'procurement.manage',
                    'fleet.view', 'fleet.manage',
                ],
                'Storekeeper' => [
                    'company.view', 'attachments.view', 'attachments.create',
                    'comments.view', 'comments.create',
                    'expenses.view',
                    'inventory.view', 'inventory.manage',
                ],
                'HR' => [
                    'company.view', 'users.view', 'users.create', 'users.update',
                    'attachments.view', 'attachments.create',
                    'comments.view', 'comments.create',
                    'approvals.view',
                    'hr.view', 'hr.manage',
                ],
                'Client' => [
                    'company.view',
                    'settings.view',
                    'attachments.view',
                    'comments.view',
                    'approvals.view',
                    'expenses.view',
                    'clients.view',
                    'projects.view',
                    'wbs.view',
                    'budgets.view',
                    'finance.view',
                    'documents.view',
                ],
            ];

            foreach ($rolePermissions as $roleName => $permissions) {
                $role = Role::firstOrCreate([
                    'name' => $roleName,
                    'guard_name' => 'web',
                    'company_id' => $company->id,
                ]);
                $role->syncPermissions($permissions);
            }
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
        }
    }
}
