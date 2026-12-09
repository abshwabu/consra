<?php

namespace Database\Seeders;

use App\Models\ApprovalWorkflow;
use App\Models\Company;
use App\Models\Currency;
use App\Models\DummyExpense;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $roleSeeder = new RolesAndPermissionsSeeder();
        $roleSeeder->seedPermissions();

        $companyA = Company::firstOrCreate(
            ['slug' => 'abyssinia-builders'],
            [
                'name' => 'Abyssinia Builders PLC',
                'code' => 'ABY-001',
                'email' => 'info@abyssiniabuilders.et',
                'phone' => '+251115550101',
                'city' => 'Addis Ababa',
                'country' => 'Ethiopia',
                'tin_number' => '0012345678',
            ]
        );

        $companyB = Company::firstOrCreate(
            ['slug' => 'nile-civil-works'],
            [
                'name' => 'Nile Civil Works Ltd',
                'code' => 'NCW-001',
                'email' => 'info@nilecivil.et',
                'phone' => '+251115550202',
                'city' => 'Bahir Dar',
                'country' => 'Ethiopia',
                'tin_number' => '0087654321',
            ]
        );

        $roleSeeder->seedForCompany($companyA);
        $roleSeeder->seedForCompany($companyB);

        $this->seedCompanyData($companyA, 'abyssinia');
        $this->seedCompanyData($companyB, 'nile');
    }

    private function seedCompanyData(Company $company, string $prefix): void
    {
        app(TenantContext::class)->runAs($company->id, function () use ($company, $prefix): void {
            Currency::firstOrCreate(
                ['company_id' => $company->id, 'code' => 'USD'],
                [
                    'name' => 'US Dollar',
                    'symbol' => '$',
                    'exchange_rate_to_base' => 125.000000,
                    'decimal_places' => 2,
                    'is_base' => false,
                    'is_active' => true,
                ]
            );

            TaxRate::firstOrCreate(
                ['company_id' => $company->id, 'code' => 'VAT15'],
                [
                    'name' => 'Ethiopian VAT (15%)',
                    'rate' => 15.0000,
                    'type' => 'vat',
                    'is_default' => true,
                    'is_active' => true,
                ]
            );

            TaxRate::firstOrCreate(
                ['company_id' => $company->id, 'code' => 'WHT2'],
                [
                    'name' => 'Withholding Tax (2%)',
                    'rate' => 2.0000,
                    'type' => 'withholding',
                    'is_default' => false,
                    'is_active' => true,
                ]
            );

            $owner = $this->createUser($company, "owner@{$prefix}.test", "{$company->name} Owner", 'Owner');
            $this->createUser($company, "pm@{$prefix}.test", "{$company->name} PM", 'Project Manager');
            $this->createUser($company, "accountant@{$prefix}.test", "{$company->name} Accountant", 'Accountant');
            $this->createUser($company, "client@{$prefix}.test", "{$company->name} Client", 'Client');

            $workflow = ApprovalWorkflow::firstOrCreate(
                ['company_id' => $company->id, 'code' => 'EXPENSE_DEFAULT'],
                [
                    'name' => 'Standard Expense Approval',
                    'approvable_type' => DummyExpense::class,
                    'description' => 'Multi-step threshold-based expense approval workflow.',
                    'is_active' => true,
                ]
            );

            if ($workflow->steps()->count() === 0) {
                $workflow->steps()->createMany([
                    [
                        'step_order' => 1,
                        'name' => 'Project Manager Review',
                        'role_name' => 'Project Manager',
                        'min_amount' => null,
                        'max_amount' => null,
                        'is_required' => true,
                        'allow_self_approval' => false,
                    ],
                    [
                        'step_order' => 2,
                        'name' => 'Accountant Verification',
                        'role_name' => 'Accountant',
                        'min_amount' => 10000,
                        'max_amount' => null,
                        'is_required' => true,
                        'allow_self_approval' => false,
                    ],
                    [
                        'step_order' => 3,
                        'name' => 'Owner Final Sign-off',
                        'role_name' => 'Owner',
                        'min_amount' => 50000,
                        'max_amount' => null,
                        'is_required' => true,
                        'allow_self_approval' => false,
                    ],
                ]);
            }

            DummyExpense::firstOrCreate(
                ['company_id' => $company->id, 'reference_number' => strtoupper($prefix) . '-EXP-001'],
                [
                    'requested_by' => $owner->id,
                    'title' => 'Site Mobilization & Cement Purchase',
                    'description' => 'Initial cement batch for foundation works.',
                    'amount' => 65000.00,
                    'currency' => 'ETB',
                    'expense_date' => now()->toDateString(),
                    'approval_status' => 'draft',
                ]
            );
        });
    }

    private function createUser(Company $company, string $email, string $name, string $role): User
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'company_id' => $company->id,
                'name' => $name,
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );

        $company->users()->syncWithoutDetaching([$user->id => ['is_default' => true]]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
        $user->assignRole($role);

        return $user;
    }
}
