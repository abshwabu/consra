<?php

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Client;
use App\Models\CostCode;
use App\Models\FiscalPeriod;
use App\Models\Project;
use App\Models\VendorBill;
use App\Services\AccountingReportService;
use App\Services\PostingService;
use App\Support\Tenancy\TenantContext;

it('rejects unbalanced journal entries, missing project/cost code on expenses, and closed period postings', function () {
    ['company' => $company, 'user' => $accountant] = createCompanyWithUser('Ledger Co', 'Accountant');

    app(TenantContext::class)->runAs($company->id, function () use ($accountant): void {
        $cash = Account::query()->where('code', '1010')->firstOrFail();
        $cost = Account::query()->where('code', '5000')->firstOrFail();
        $project = Project::create(['code' => 'PRJ-FIN', 'name' => 'Finance Tower']);
        $costCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();

        $posting = app(PostingService::class);

        // 1. Unbalanced entry rejected
        expect(fn () => $posting->postJournal([
            'entry_date' => '2026-12-09',
            'description' => 'Unbalanced test',
        ], [
            ['account_id' => $cash->id, 'debit' => 1000],
            ['account_id' => $cost->id, 'project_id' => $project->id, 'cost_code_id' => $costCode->id, 'credit' => 900],
        ], $accountant))->toThrow(InvalidArgumentException::class);

        // 2. Expense without project_id & cost_code_id rejected
        expect(fn () => $posting->postJournal([
            'entry_date' => '2026-12-09',
            'description' => 'Missing cost code',
        ], [
            ['account_id' => $cost->id, 'debit' => 500],
            ['account_id' => $cash->id, 'credit' => 500],
        ], $accountant))->toThrow(InvalidArgumentException::class);

        // 3. Closed fiscal period rejected
        FiscalPeriod::create([
            'name' => '2026-11',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'status' => 'closed',
        ]);

        expect(fn () => $posting->postJournal([
            'entry_date' => '2026-11-15',
            'description' => 'Closed period posting',
        ], [
            ['account_id' => $cost->id, 'project_id' => $project->id, 'cost_code_id' => $costCode->id, 'debit' => 500],
            ['account_id' => $cash->id, 'credit' => 500],
        ], $accountant))->toThrow(InvalidArgumentException::class);
    });
});

it('posts vendor bills, FX payments, IPC progress billing, and produces balanced financial statements', function () {
    ['company' => $company, 'user' => $accountant] = createCompanyWithUser('Full Fin Co', 'Accountant');

    app(TenantContext::class)->runAs($company->id, function () use ($accountant): void {
        $posting = app(PostingService::class);
        $reports = app(AccountingReportService::class);

        $cashAccount = Account::query()->where('code', '1010')->firstOrFail();
        $bank = BankAccount::create([
            'account_id' => $cashAccount->id,
            'name' => 'CBE Main ETB',
            'type' => 'bank',
            'currency' => 'ETB',
            'current_balance' => 500000,
        ]);

        $client = Client::create(['code' => 'CL-FIN', 'name' => 'Addis Metro Corp']);
        $costCode = CostCode::query()->where('code', '02-MAT')->firstOrFail();
        $project = Project::create([
            'client_id' => $client->id,
            'code' => 'PRJ-PROFIT',
            'name' => 'Commercial Plaza',
            'contract_value' => 1000000,
            'progress_percent' => 30,
        ]);

        // 1. Vendor Bill in USD (1000 USD @ 120 ETB = 120,000 ETB subtotal, 15% VAT, 2% WHT)
        $bill = VendorBill::create([
            'project_id' => $project->id,
            'cost_code_id' => $costCode->id,
            'vendor_name' => 'Global Steel Co',
            'bill_number' => 'BILL-001',
            'bill_date' => '2026-12-05',
            'due_date' => '2026-12-20',
            'currency' => 'USD',
            'exchange_rate' => 120,
            'subtotal' => 1000,
            'vat_rate' => 15,
            'withholding_rate' => 2,
        ]);

        $posting->postVendorBill($bill, $accountant);

        // Pay 1000 USD at rate 118 ETB -> realized FX gain of (120 - 118) * 1000 = 2,000 ETB
        $payment = $posting->postVendorPayment($bill->fresh(), $bank, (float) $bill->net_payable, '2026-12-08', $accountant, 118);
        expect((float) $payment->fx_gain_loss)->toBeGreaterThan(0);

        // 2. IPC Progress Billing (30% of 1,000,000 = 300,000 gross, 10% retention = 30,000, 20,000 advance recovery)
        $ipc = $posting->createIpcFromProgress($project, $client, 30, 10, 20000, $accountant);
        expect((float) $ipc->gross_amount)->toBe(300000.0)
            ->and((float) $ipc->retention_amount)->toBe(30000.0);

        $posting->postClientReceipt($ipc, $bank, (float) $ipc->net_receivable, '2026-12-09', $accountant);

        // 3. Verify Trial Balance, Balance Sheet, Project P&L, WIP, Cash Flow, and Exports
        $tb = $reports->trialBalance();
        $bs = $reports->balanceSheet();
        $pnl = $reports->profitAndLoss(null, null, $project->id);
        $wip = $reports->wipSchedule();
        $cf = $reports->projectCashFlowAndProfitability($project);

        expect($tb['is_balanced'])->toBeTrue()
            ->and($tb['total_debit'])->toBe($tb['total_credit'])
            ->and($bs['is_balanced'])->toBeTrue()
            ->and($pnl['total_expense'])->toBe(120000.0)
            ->and($pnl['total_revenue'])->toBeGreaterThan(300000.0) // 300,000 + FX gain
            ->and($wip[0]['earned_revenue'])->toBe(300000.0)
            ->and($cf['cash_flow']['actual_inflow'])->toBe((float) $ipc->net_receivable);

        // Verify Excel & PDF export files are generated cleanly
        $xlsx = $reports->exportTrialBalanceXlsx();
        $pdf = $reports->exportSimplePdf('Trial Balance', ['1010 Cash | Dr: 100 | Cr: 0']);
        expect(file_exists($xlsx))->toBeTrue()
            ->and(file_exists($pdf))->toBeTrue()
            ->and(str_starts_with((string) file_get_contents($pdf), '%PDF-1.4'))->toBeTrue();

        @unlink($xlsx);
        @unlink($pdf);
    });
});
