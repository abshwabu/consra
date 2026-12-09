<?php

use App\Models\ApprovalRequest;
use App\Models\ApprovalWorkflow;
use App\Models\DummyExpense;
use App\Services\ApprovalService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Sanctum\Sanctum;

function seedExpenseWorkflow(int $companyId): ApprovalWorkflow
{
    $workflow = ApprovalWorkflow::create([
        'company_id' => $companyId,
        'name' => 'Expense Multi-Step',
        'code' => 'EXP_MULTI',
        'approvable_type' => DummyExpense::class,
        'is_active' => true,
    ]);

    $workflow->steps()->createMany([
        [
            'step_order' => 1,
            'name' => 'PM Review',
            'role_name' => 'Project Manager',
            'min_amount' => null,
            'max_amount' => null,
            'is_required' => true,
            'allow_self_approval' => false,
        ],
        [
            'step_order' => 2,
            'name' => 'Accountant Check',
            'role_name' => 'Accountant',
            'min_amount' => 10000,
            'max_amount' => null,
            'is_required' => true,
            'allow_self_approval' => false,
        ],
        [
            'step_order' => 3,
            'name' => 'Owner Sign-Off',
            'role_name' => 'Owner',
            'min_amount' => 50000,
            'max_amount' => null,
            'is_required' => true,
            'allow_self_approval' => false,
        ],
    ]);

    return $workflow;
}

it('routes low-amount dummy expense through single step only', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('Flow Co', 'Owner');
    $engineer = addUserToCompany($company, 'Site Engineer');
    $pm = addUserToCompany($company, 'Project Manager');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $engineer, $pm): void {
        seedExpenseWorkflow($company->id);

        $expense = DummyExpense::create([
            'requested_by' => $engineer->id,
            'reference_number' => 'EXP-LOW-1',
            'title' => 'Small Hardware Purchase',
            'amount' => 5000,
            'expense_date' => now()->toDateString(),
        ]);

        $request = $expense->submitForApproval($engineer);

        expect($request->status)->toBe(ApprovalRequest::STATUS_IN_PROGRESS)
            ->and($request->current_step_order)->toBe(1)
            ->and($expense->fresh()->approval_status)->toBe('pending_approval');

        $service = app(ApprovalService::class);
        $completed = $service->approve($request, $pm, 'Approved by PM');

        expect($completed->status)->toBe(ApprovalRequest::STATUS_APPROVED)
            ->and($completed->current_step_order)->toBeNull()
            ->and($expense->fresh()->approval_status)->toBe('approved')
            ->and($expense->fresh()->approved_at)->not->toBeNull();
    });
});

it('routes high-amount dummy expense through all threshold steps and enforces roles', function () {
    ['company' => $company, 'user' => $owner] = createCompanyWithUser('High Flow Co', 'Owner');
    $engineer = addUserToCompany($company, 'Site Engineer');
    $pm = addUserToCompany($company, 'Project Manager');
    $accountant = addUserToCompany($company, 'Accountant');

    app(TenantContext::class)->runAs($company->id, function () use ($company, $engineer, $pm, $accountant, $owner): void {
        seedExpenseWorkflow($company->id);

        $expense = DummyExpense::create([
            'requested_by' => $engineer->id,
            'reference_number' => 'EXP-HIGH-1',
            'title' => 'Excavator Rental',
            'amount' => 75000,
            'expense_date' => now()->toDateString(),
        ]);

        $service = app(ApprovalService::class);
        $request = $expense->submitForApproval($engineer);

        // Owner cannot skip Step 1 (PM)
        expect(fn () => $service->approve($request, $owner))->toThrow(AuthorizationException::class);

        // Step 1: PM approves -> advances to Step 2 (Accountant)
        $request = $service->approve($request, $pm, 'PM OK');
        expect($request->status)->toBe(ApprovalRequest::STATUS_IN_PROGRESS)
            ->and($request->current_step_order)->toBe(2);

        // Step 2: Accountant approves -> advances to Step 3 (Owner)
        $request = $service->approve($request, $accountant, 'Budget verified');
        expect($request->status)->toBe(ApprovalRequest::STATUS_IN_PROGRESS)
            ->and($request->current_step_order)->toBe(3);

        // Step 3: Owner approves -> Completed
        $request = $service->approve($request, $owner, 'Final sign-off');
        expect($request->status)->toBe(ApprovalRequest::STATUS_APPROVED)
            ->and($request->actions)->toHaveCount(3)
            ->and($expense->fresh()->approval_status)->toBe('approved');
    });
});

it('blocks self-approval and supports rejection via API v1', function () {
    ['company' => $company] = createCompanyWithUser('Reject Co', 'Owner');
    $pm = addUserToCompany($company, 'Project Manager');
    $accountant = addUserToCompany($company, 'Accountant');

    app(TenantContext::class)->runAs($company->id, fn () => seedExpenseWorkflow($company->id));

    $expense = app(TenantContext::class)->runAs($company->id, fn () => DummyExpense::create([
        'requested_by' => $pm->id,
        'reference_number' => 'EXP-REJ-1',
        'title' => 'Unverified Claim',
        'amount' => 15000,
        'expense_date' => now()->toDateString(),
    ]));

    // PM submits their own expense
    Sanctum::actingAs($pm);
    $submitResponse = $this->postJson("/api/v1/dummy-expenses/{$expense->id}/submit")
        ->assertCreated();

    $requestId = $submitResponse->json('data.id');

    // PM cannot self-approve Step 1
    $this->postJson("/api/v1/approvals/{$requestId}/approve", ['comment' => 'Self'])
        ->assertForbidden();

    // Update step 1 to allow_self_approval = true? No, test rejection by Accountant if PM wasn't requester:
    // Let's have Accountant reject after another PM approves, or test rejection directly by another PM
    $pm2 = addUserToCompany($company, 'Project Manager');
    Sanctum::actingAs($pm2);

    $this->postJson("/api/v1/approvals/{$requestId}/reject", ['comment' => 'Missing quotation'])
        ->assertOk()
        ->assertJsonPath('data.status', ApprovalRequest::STATUS_REJECTED);

    expect($expense->fresh()->approval_status)->toBe('rejected');
});
