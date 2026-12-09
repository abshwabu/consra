<?php

use App\Models\DummyExpense;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

it('seeds all 10 construction ERP roles for a company', function () {
    ['company' => $company] = createCompanyWithUser('Role Test Co');

    $roles = Role::query()
        ->where('company_id', $company->id)
        ->pluck('name')
        ->all();

    expect($roles)->toEqualCanonicalizing(RolesAndPermissionsSeeder::ROLES);
});

it('enforces client role as strictly read-only', function () {
    ['company' => $company] = createCompanyWithUser('Client Portal Co');
    $client = addUserToCompany($company, 'Client');

    Sanctum::actingAs($client);

    $this->getJson('/api/v1/dummy-expenses')->assertOk();

    $this->postJson('/api/v1/dummy-expenses', [
        'reference_number' => 'CLI-001',
        'title' => 'Unauthorized Expense',
        'amount' => 500,
        'expense_date' => now()->toDateString(),
    ])->assertForbidden()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'FORBIDDEN');
});

it('isolates roles per company', function () {
    ['company' => $companyA, 'user' => $ownerA] = createCompanyWithUser('Company One', 'Owner');
    ['company' => $companyB] = createCompanyWithUser('Company Two', 'Owner');

    $registrar = app(PermissionRegistrar::class);

    $registrar->setPermissionsTeamId($companyA->id);
    $ownerA->unsetRelation('roles');
    expect($ownerA->hasRole('Owner'))->toBeTrue();

    $registrar->setPermissionsTeamId($companyB->id);
    $ownerA->unsetRelation('roles');
    expect($ownerA->hasRole('Owner'))->toBeFalse();
});

it('returns consistent validation error format on API v1', function () {
    ['user' => $owner] = createCompanyWithUser('Validation Co', 'Owner');
    Sanctum::actingAs($owner);

    $this->postJson('/api/v1/dummy-expenses', [])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['success', 'message', 'code', 'errors' => ['reference_number', 'title', 'amount', 'expense_date']]);
});
