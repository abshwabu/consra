<?php

use App\Models\DummyExpense;
use App\Models\TaxRate;
use App\Support\Tenancy\TenantContext;
use Laravel\Sanctum\Sanctum;

it('scopes eloquent queries to the active company', function () {
    ['company' => $companyA, 'user' => $userA] = createCompanyWithUser('Company A');
    ['company' => $companyB, 'user' => $userB] = createCompanyWithUser('Company B');

    $context = app(TenantContext::class);

    $expenseA = $context->runAs($companyA->id, fn () => DummyExpense::create([
        'requested_by' => $userA->id,
        'reference_number' => 'A-001',
        'title' => 'Company A Expense',
        'amount' => 1500,
        'expense_date' => now()->toDateString(),
    ]));

    $expenseB = $context->runAs($companyB->id, fn () => DummyExpense::create([
        'requested_by' => $userB->id,
        'reference_number' => 'B-001',
        'title' => 'Company B Expense',
        'amount' => 2500,
        'expense_date' => now()->toDateString(),
    ]));

    $context->runAs($companyA->id, function () use ($expenseA, $expenseB): void {
        $ids = DummyExpense::query()->pluck('id')->all();
        expect($ids)->toBe([$expenseA->id])
            ->and(DummyExpense::query()->find($expenseB->id))->toBeNull();
    });
});

it('prevents user in company A from reading or writing company B data via API', function () {
    ['company' => $companyA, 'user' => $userA] = createCompanyWithUser('Alpha Construction');
    ['company' => $companyB, 'user' => $userB] = createCompanyWithUser('Beta Construction');

    $expenseB = app(TenantContext::class)->runAs($companyB->id, fn () => DummyExpense::create([
        'requested_by' => $userB->id,
        'reference_number' => 'BETA-001',
        'title' => 'Beta Confidential Expense',
        'amount' => 9000,
        'expense_date' => now()->toDateString(),
    ]));

    $taxB = app(TenantContext::class)->runAs($companyB->id, fn () => TaxRate::create([
        'name' => 'Beta Tax',
        'code' => 'BTAX',
        'rate' => 15,
        'type' => 'vat',
    ]));

    Sanctum::actingAs($userA);

    // Listing only shows Company A (empty)
    $this->getJson('/api/v1/dummy-expenses')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);

    // Direct show/update/delete of Company B resource returns 404 due to global scope
    $this->getJson("/api/v1/dummy-expenses/{$expenseB->id}")
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'NOT_FOUND');

    $this->putJson("/api/v1/dummy-expenses/{$expenseB->id}", ['title' => 'Hacked'])
        ->assertNotFound();

    $this->deleteJson("/api/v1/dummy-expenses/{$expenseB->id}")
        ->assertNotFound();

    $this->deleteJson("/api/v1/tax-rates/{$taxB->id}")
        ->assertNotFound();

    // Spoofing X-Company-ID header for Company B is rejected with 403
    $this->withHeaders(['X-Company-ID' => (string) $companyB->id])
        ->getJson('/api/v1/dummy-expenses')
        ->assertForbidden()
        ->assertJsonPath('code', 'TENANT_ACCESS_DENIED');

    // Policy check directly also denies cross-tenant access
    expect($userA->can('view', $expenseB))->toBeFalse()
        ->and($userA->can('update', $expenseB))->toBeFalse()
        ->and($userA->can('delete', $expenseB))->toBeFalse();
});
