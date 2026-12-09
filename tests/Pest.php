<?php

use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;

pest()->extend(Tests\TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(function (): void {
        app(TenantContext::class)->clear();
    })
    ->in('Feature');

/**
 * @return array{company: Company, user: User}
 */
function createCompanyWithUser(string $companyName, string $role = 'Owner', ?string $email = null): array
{
    $company = Company::create([
        'name' => $companyName,
    ]);

    (new RolesAndPermissionsSeeder())->seedForCompany($company);

    $user = User::factory()->create([
        'company_id' => $company->id,
        'email' => $email ?? strtolower(str_replace(' ', '.', $companyName . '.' . $role)) . '.' . uniqid() . '@test.et',
    ]);

    $company->users()->syncWithoutDetaching([$user->id => ['is_default' => true]]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
    $user->assignRole($role);

    return ['company' => $company, 'user' => $user];
}

function addUserToCompany(Company $company, string $role): User
{
    $user = User::factory()->create([
        'company_id' => $company->id,
    ]);

    $company->users()->syncWithoutDetaching([$user->id => ['is_default' => true]]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
    $user->assignRole($role);

    return $user;
}
