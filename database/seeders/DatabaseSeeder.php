<?php

namespace Database\Seeders;

use App\Models\ApprovalWorkflow;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\Company;
use App\Models\Currency;
use App\Models\DailySiteReport;
use App\Models\DummyExpense;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\ProjectRisk;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\WbsItem;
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
            $pm = $this->createUser($company, "pm@{$prefix}.test", "{$company->name} PM", 'Project Manager');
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

            $client = Client::firstOrCreate(
                ['company_id' => $company->id, 'code' => strtoupper($prefix) . '-CL-01'],
                [
                    'name' => $prefix === 'abyssinia' ? 'Ethiopian Roads Authority' : 'Commercial Bank of Ethiopia',
                    'email' => "client-org@{$prefix}.et",
                    'phone' => '+251115550900',
                    'city' => 'Addis Ababa',
                ]
            );

            $project1 = Project::firstOrCreate(
                ['company_id' => $company->id, 'code' => strtoupper($prefix) . '-PRJ-01'],
                [
                    'client_id' => $client->id,
                    'project_manager_id' => $pm->id,
                    'name' => $prefix === 'abyssinia' ? 'Bole Commercial Tower G+14' : 'Bahir Dar Bridge Expansion',
                    'type' => 'commercial',
                    'status' => 'active',
                    'site_location' => $prefix === 'abyssinia' ? 'Bole, Addis Ababa' : 'Bahir Dar',
                    'contract_value' => 45000000.00,
                    'currency' => 'ETB',
                    'planned_start_date' => now()->subMonths(2)->toDateString(),
                    'planned_end_date' => now()->addMonths(10)->toDateString(),
                    'progress_percent' => 48.50,
                ]
            );

            $project2 = Project::firstOrCreate(
                ['company_id' => $company->id, 'code' => strtoupper($prefix) . '-PRJ-02'],
                [
                    'client_id' => $client->id,
                    'project_manager_id' => $pm->id,
                    'name' => $prefix === 'abyssinia' ? 'Hawassa Industrial Warehouse' : 'Gondar Civic Center',
                    'type' => 'industrial',
                    'status' => 'active',
                    'site_location' => $prefix === 'abyssinia' ? 'Hawassa' : 'Gondar',
                    'contract_value' => 18500000.00,
                    'currency' => 'ETB',
                    'planned_start_date' => now()->subMonth()->toDateString(),
                    'planned_end_date' => now()->addMonths(6)->toDateString(),
                    'progress_percent' => 25.00,
                ]
            );

            WbsItem::firstOrCreate(
                ['company_id' => $company->id, 'project_id' => $project1->id, 'code' => '1.0'],
                [
                    'title' => 'Substructure & Foundation',
                    'node_type' => WbsItem::TYPE_PHASE,
                    'status' => 'in_progress',
                    'progress_percent' => 80,
                    'budget_amount' => 12000000,
                ]
            );

            ProjectBudget::firstOrCreate(
                ['company_id' => $company->id, 'project_id' => $project1->id, 'version' => 1],
                [
                    'name' => 'Approved Baseline Budget',
                    'status' => 'approved',
                    'is_current' => true,
                    'total_budget' => 38000000,
                    'contingency_amount' => 2000000,
                    'created_by' => $pm->id,
                    'approved_by' => $owner->id,
                    'approved_at' => now(),
                ]
            );

            ClientInvoice::firstOrCreate(
                ['company_id' => $company->id, 'invoice_number' => strtoupper($prefix) . '-IPC-01'],
                [
                    'project_id' => $project1->id,
                    'client_id' => $client->id,
                    'invoice_date' => now()->subDays(10)->toDateString(),
                    'due_date' => now()->addDays(20)->toDateString(),
                    'is_ipc' => true,
                    'ipc_number' => 1,
                    'measured_percent' => 25,
                    'gross_amount' => 10000000,
                    'retention_percent' => 10,
                    'vat_rate' => 15,
                    'received_amount' => 4000000,
                    'currency' => 'ETB',
                    'status' => 'issued',
                ]
            );

            ProjectRisk::firstOrCreate(
                ['company_id' => $company->id, 'project_id' => $project1->id, 'risk_code' => 'RSK-001'],
                [
                    'title' => 'Reinforcement Steel Price Volatility',
                    'category' => 'cost',
                    'probability' => 4,
                    'impact' => 4,
                    'status' => 'mitigating',
                    'mitigation_plan' => 'Lock framework agreement with local mill.',
                    'owner_id' => $pm->id,
                    'created_by' => $pm->id,
                ]
            );

            DailySiteReport::firstOrCreate(
                ['company_id' => $company->id, 'project_id' => $project1->id, 'report_date' => now()->toDateString()],
                [
                    'submitted_by' => $pm->id,
                    'weather' => 'sunny',
                    'workforce_count' => 42,
                    'work_done' => 'Completed footing reinforcement and concrete pour for Grid A-D.',
                    'status' => 'submitted',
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
