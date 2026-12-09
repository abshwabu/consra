<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ClientReceipt;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Project;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PostingService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly BudgetService $budgetService,
    ) {}

    /**
     * Post a balanced double-entry journal entry.
     *
     * @param  array{entry_date: string, description: string, journal_number?: string, currency?: string, exchange_rate?: float, reference_type?: string, reference_id?: int}  $header
     * @param  list<array{account_id: int, debit?: float, credit?: float, project_id?: int|null, cost_code_id?: int|null, description?: string|null}>  $lines
     */
    public function postJournal(array $header, array $lines, ?User $actor = null): JournalEntry
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal entry must have at least two lines.');
        }

        $companyId = $this->tenantContext->getCompanyId() ?? $actor?->company_id;
        if (! $companyId) {
            throw new InvalidArgumentException('Company context is required to post a journal entry.');
        }

        $entryDate = $header['entry_date'];
        $period = FiscalPeriod::query()
            ->where('company_id', $companyId)
            ->whereDate('start_date', '<=', $entryDate)
            ->whereDate('end_date', '>=', $entryDate)
            ->first();

        if ($period && ! $period->isOpen()) {
            throw new InvalidArgumentException("Cannot post to a {$period->status} fiscal period ({$period->name}).");
        }

        $rate = (float) ($header['exchange_rate'] ?? 1.0);
        if ($rate <= 0) {
            throw new InvalidArgumentException('Exchange rate must be greater than zero.');
        }

        $totalDebit = 0.0;
        $totalCredit = 0.0;

        $accountIds = array_unique(array_column($lines, 'account_id'));
        $accounts = Account::query()->where('company_id', $companyId)->whereIn('id', $accountIds)->get()->keyBy('id');

        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);

            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)) {
                throw new InvalidArgumentException('Each journal line must have either a non-negative debit or credit, not both.');
            }

            /** @var Account|null $account */
            $account = $accounts->get($line['account_id']);
            if (! $account) {
                throw new InvalidArgumentException("Account {$line['account_id']} not found in active company.");
            }

            if ($account->type === 'expense' && (empty($line['project_id']) || empty($line['cost_code_id']))) {
                throw new InvalidArgumentException("Expense posting to {$account->code} must carry both project_id and cost_code_id.");
            }

            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        if (abs($totalDebit - $totalCredit) >= 0.01) {
            throw new InvalidArgumentException("Unbalanced journal entry: debits ({$totalDebit}) must equal credits ({$totalCredit}).");
        }

        if ($totalDebit <= 0) {
            throw new InvalidArgumentException('Journal entry total must be greater than zero.');
        }

        return DB::transaction(function () use ($companyId, $period, $header, $lines, $rate, $actor, $entryDate): JournalEntry {
            $journalNumber = $header['journal_number'] ?? ('JE-' . strtoupper(uniqid()));

            $entry = JournalEntry::create([
                'company_id' => $companyId,
                'fiscal_period_id' => $period?->id,
                'journal_number' => $journalNumber,
                'entry_date' => $entryDate,
                'reference_type' => $header['reference_type'] ?? null,
                'reference_id' => $header['reference_id'] ?? null,
                'description' => $header['description'],
                'currency' => $header['currency'] ?? 'ETB',
                'exchange_rate' => $rate,
                'status' => 'posted',
                'posted_by' => $actor?->id,
                'posted_at' => now(),
            ]);

            foreach ($lines as $line) {
                $debit = round((float) ($line['debit'] ?? 0), 2);
                $credit = round((float) ($line['credit'] ?? 0), 2);

                JournalLine::create([
                    'company_id' => $companyId,
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'project_id' => $line['project_id'] ?? null,
                    'cost_code_id' => $line['cost_code_id'] ?? null,
                    'description' => $line['description'] ?? null,
                    'debit' => $debit,
                    'credit' => $credit,
                    'base_debit' => round($debit * $rate, 2),
                    'base_credit' => round($credit * $rate, 2),
                ]);
            }

            return $entry->load('lines');
        });
    }

    public function postVendorBill(VendorBill $bill, User $actor): VendorBill
    {
        if (($bill->status ?? 'draft') !== 'draft') {
            throw new InvalidArgumentException('Only draft vendor bills can be posted.');
        }

        return DB::transaction(function () use ($bill, $actor): VendorBill {
            $costAccount = $this->accountByCode($bill->company_id, '5000');
            $vatInput = $this->accountByCode($bill->company_id, '1130');
            $whtPayable = $this->accountByCode($bill->company_id, '2110');
            $apAccount = $this->accountByCode($bill->company_id, '2000');

            $lines = [
                [
                    'account_id' => $costAccount->id,
                    'project_id' => $bill->project_id,
                    'cost_code_id' => $bill->cost_code_id,
                    'debit' => (float) $bill->subtotal,
                    'description' => "Bill {$bill->bill_number} - {$bill->vendor_name}",
                ],
            ];

            if ((float) $bill->vat_amount > 0) {
                $lines[] = [
                    'account_id' => $vatInput->id,
                    'project_id' => $bill->project_id,
                    'debit' => (float) $bill->vat_amount,
                    'description' => "VAT Input on {$bill->bill_number}",
                ];
            }

            if ((float) $bill->withholding_amount > 0) {
                $lines[] = [
                    'account_id' => $whtPayable->id,
                    'project_id' => $bill->project_id,
                    'credit' => (float) $bill->withholding_amount,
                    'description' => "Withholding Tax on {$bill->bill_number}",
                ];
            }

            $lines[] = [
                'account_id' => $apAccount->id,
                'project_id' => $bill->project_id,
                'credit' => (float) $bill->net_payable,
                'description' => "AP Payable - {$bill->vendor_name}",
            ];

            $je = $this->postJournal([
                'entry_date' => $bill->bill_date->toDateString(),
                'description' => "Vendor Bill {$bill->bill_number} ({$bill->vendor_name})",
                'currency' => $bill->currency ?: 'ETB',
                'exchange_rate' => (float) ($bill->exchange_rate ?: 1.0),
                'reference_type' => VendorBill::class,
                'reference_id' => $bill->id,
            ], $lines, $actor);

            $bill->update([
                'status' => 'posted',
                'journal_entry_id' => $je->id,
            ]);

            $this->budgetService->postActual($bill->project, $actor, [
                'cost_code_id' => $bill->cost_code_id,
                'source_type' => 'invoice',
                'reference_number' => $bill->bill_number,
                'description' => "Vendor Bill: {$bill->vendor_name}",
                'amount' => round((float) $bill->subtotal * (float) ($bill->exchange_rate ?: 1.0), 2),
                'incurred_date' => $bill->bill_date->toDateString(),
            ]);

            return $bill->fresh(['journalEntry.lines']);
        });
    }

    public function postVendorPayment(
        VendorBill $bill,
        BankAccount $bank,
        float $amount,
        string $paymentDate,
        User $actor,
        ?float $paymentRate = null,
    ): VendorPayment {
        $rate = $paymentRate ?? (float) $bill->exchange_rate;
        $billRate = (float) $bill->exchange_rate;
        $baseApCleared = round($amount * $billRate, 2);
        $baseCashPaid = round($amount * $rate, 2);
        $fxGainLoss = round($baseApCleared - $baseCashPaid, 2); // positive = gain

        return DB::transaction(function () use ($bill, $bank, $amount, $paymentDate, $actor, $rate, $baseApCleared, $baseCashPaid, $fxGainLoss): VendorPayment {
            $apAccount = $this->accountByCode($bill->company_id, '2000');
            $fxAccount = $this->accountByCode($bill->company_id, '4900');

            // Post in base currency when FX differs, else transaction currency
            $lines = [
                [
                    'account_id' => $apAccount->id,
                    'project_id' => $bill->project_id,
                    'debit' => $fxGainLoss != 0.0 ? $baseApCleared : $amount,
                    'description' => "Payment for {$bill->bill_number}",
                ],
                [
                    'account_id' => $bank->account_id,
                    'project_id' => $bill->project_id,
                    'credit' => $fxGainLoss != 0.0 ? $baseCashPaid : $amount,
                    'description' => "Bank disbursement ({$bank->name})",
                ],
            ];

            if ($fxGainLoss > 0) {
                $lines[] = [
                    'account_id' => $fxAccount->id,
                    'project_id' => $bill->project_id,
                    'credit' => $fxGainLoss,
                    'description' => 'Realized FX Gain',
                ];
            } elseif ($fxGainLoss < 0) {
                $lines[] = [
                    'account_id' => $fxAccount->id,
                    'project_id' => $bill->project_id,
                    'debit' => abs($fxGainLoss),
                    'description' => 'Realized FX Loss',
                ];
            }

            $je = $this->postJournal([
                'entry_date' => $paymentDate,
                'description' => "Vendor Payment for {$bill->bill_number}",
                'currency' => $fxGainLoss != 0.0 ? 'ETB' : $bill->currency,
                'exchange_rate' => $fxGainLoss != 0.0 ? 1.0 : $rate,
                'reference_type' => VendorBill::class,
                'reference_id' => $bill->id,
            ], $lines, $actor);

            $payment = VendorPayment::create([
                'company_id' => $bill->company_id,
                'vendor_bill_id' => $bill->id,
                'bank_account_id' => $bank->id,
                'payment_number' => 'PAY-' . strtoupper(uniqid()),
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'currency' => $bill->currency,
                'exchange_rate' => $rate,
                'fx_gain_loss' => $fxGainLoss,
                'journal_entry_id' => $je->id,
            ]);

            $newPaid = round((float) $bill->paid_amount + $amount, 2);
            $bill->update([
                'paid_amount' => $newPaid,
                'status' => $newPaid >= (float) $bill->net_payable ? 'paid' : 'partially_paid',
            ]);

            $bank->decrement('current_balance', $amount);

            return $payment;
        });
    }

    public function createIpcFromProgress(
        Project $project,
        Client $client,
        float $measuredPercent,
        float $retentionPercent,
        float $advanceRecoveryAmount,
        User $actor,
        ?string $invoiceNumber = null,
    ): ClientInvoice {
        $gross = round((float) $project->contract_value * ($measuredPercent / 100), 2);
        $nextIpc = ((int) ClientInvoice::query()->where('project_id', $project->id)->where('is_ipc', true)->max('ipc_number')) + 1;

        $invoice = ClientInvoice::create([
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'client_id' => $client->id,
            'invoice_number' => $invoiceNumber ?? sprintf('IPC-%s-%02d', $project->code, $nextIpc),
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'is_ipc' => true,
            'ipc_number' => $nextIpc,
            'measured_percent' => $measuredPercent,
            'gross_amount' => $gross,
            'retention_percent' => $retentionPercent,
            'advance_recovery_amount' => $advanceRecoveryAmount,
            'vat_rate' => 15.00,
            'currency' => $project->currency ?? 'ETB',
            'exchange_rate' => 1.0,
            'status' => 'draft',
        ]);

        return $this->postClientInvoice($invoice, $actor);
    }

    public function postClientInvoice(ClientInvoice $invoice, User $actor): ClientInvoice
    {
        if (($invoice->status ?? 'draft') !== 'draft') {
            throw new InvalidArgumentException('Only draft client invoices can be posted.');
        }

        return DB::transaction(function () use ($invoice, $actor): ClientInvoice {
            $ar = $this->accountByCode($invoice->company_id, '1100');
            $retentionRec = $this->accountByCode($invoice->company_id, '1110');
            $advanceLiab = $this->accountByCode($invoice->company_id, '2020');
            $revenue = $this->accountByCode($invoice->company_id, '4000');
            $vatOutput = $this->accountByCode($invoice->company_id, '2100');

            $lines = [];

            if ((float) $invoice->net_receivable > 0) {
                $lines[] = [
                    'account_id' => $ar->id,
                    'project_id' => $invoice->project_id,
                    'debit' => (float) $invoice->net_receivable,
                    'description' => "AR Invoice {$invoice->invoice_number}",
                ];
            }

            if ((float) $invoice->retention_amount > 0) {
                $lines[] = [
                    'account_id' => $retentionRec->id,
                    'project_id' => $invoice->project_id,
                    'debit' => (float) $invoice->retention_amount,
                    'description' => "Retention held on {$invoice->invoice_number}",
                ];
            }

            if ((float) $invoice->advance_recovery_amount > 0) {
                $lines[] = [
                    'account_id' => $advanceLiab->id,
                    'project_id' => $invoice->project_id,
                    'debit' => (float) $invoice->advance_recovery_amount,
                    'description' => "Advance payment recovery on {$invoice->invoice_number}",
                ];
            }

            $lines[] = [
                'account_id' => $revenue->id,
                'project_id' => $invoice->project_id,
                'credit' => (float) $invoice->gross_amount,
                'description' => "Contract Revenue ({$invoice->invoice_number})",
            ];

            if ((float) $invoice->vat_amount > 0) {
                $lines[] = [
                    'account_id' => $vatOutput->id,
                    'project_id' => $invoice->project_id,
                    'credit' => (float) $invoice->vat_amount,
                    'description' => "VAT Output on {$invoice->invoice_number}",
                ];
            }

            $je = $this->postJournal([
                'entry_date' => $invoice->invoice_date->toDateString(),
                'description' => "Client Invoice {$invoice->invoice_number}",
                'currency' => $invoice->currency,
                'exchange_rate' => (float) $invoice->exchange_rate,
                'reference_type' => ClientInvoice::class,
                'reference_id' => $invoice->id,
            ], $lines, $actor);

            $invoice->update([
                'status' => 'posted',
                'journal_entry_id' => $je->id,
            ]);

            return $invoice->fresh();
        });
    }

    public function postClientReceipt(
        ClientInvoice $invoice,
        BankAccount $bank,
        float $amount,
        string $receiptDate,
        User $actor,
    ): ClientReceipt {
        return DB::transaction(function () use ($invoice, $bank, $amount, $receiptDate, $actor): ClientReceipt {
            $ar = $this->accountByCode($invoice->company_id, '1100');

            $je = $this->postJournal([
                'entry_date' => $receiptDate,
                'description' => "Receipt for {$invoice->invoice_number}",
                'currency' => $invoice->currency,
                'exchange_rate' => (float) $invoice->exchange_rate,
                'reference_type' => ClientInvoice::class,
                'reference_id' => $invoice->id,
            ], [
                ['account_id' => $bank->account_id, 'project_id' => $invoice->project_id, 'debit' => $amount],
                ['account_id' => $ar->id, 'project_id' => $invoice->project_id, 'credit' => $amount],
            ], $actor);

            $receipt = ClientReceipt::create([
                'company_id' => $invoice->company_id,
                'client_invoice_id' => $invoice->id,
                'bank_account_id' => $bank->id,
                'receipt_number' => 'RCP-' . strtoupper(uniqid()),
                'receipt_date' => $receiptDate,
                'amount' => $amount,
                'currency' => $invoice->currency,
                'exchange_rate' => (float) $invoice->exchange_rate,
                'journal_entry_id' => $je->id,
            ]);

            $newReceived = round((float) $invoice->received_amount + $amount, 2);
            $invoice->update([
                'received_amount' => $newReceived,
                'status' => $newReceived >= (float) $invoice->net_receivable ? 'paid' : 'partially_paid',
            ]);

            $bank->increment('current_balance', $amount);

            return $receipt;
        });
    }

    public function releaseRetention(
        Project $project,
        float $amount,
        BankAccount $bank,
        string $date,
        User $actor,
    ): JournalEntry {
        $retentionRec = $this->accountByCode($project->company_id, '1110');

        $je = $this->postJournal([
            'entry_date' => $date,
            'description' => "Retention release for project {$project->code}",
            'currency' => $project->currency ?? 'ETB',
            'reference_type' => Project::class,
            'reference_id' => $project->id,
        ], [
            ['account_id' => $bank->account_id, 'project_id' => $project->id, 'debit' => $amount],
            ['account_id' => $retentionRec->id, 'project_id' => $project->id, 'credit' => $amount],
        ], $actor);

        $bank->increment('current_balance', $amount);

        return $je;
    }

    public function reconcileBankAccount(
        BankAccount $bank,
        string $statementDate,
        float $statementBalance,
        User $actor,
    ): BankReconciliation {
        $bookBalance = (float) $bank->current_balance;
        $diff = round($statementBalance - $bookBalance, 2);

        return BankReconciliation::create([
            'company_id' => $bank->company_id,
            'bank_account_id' => $bank->id,
            'statement_date' => $statementDate,
            'statement_balance' => $statementBalance,
            'book_balance' => $bookBalance,
            'difference' => $diff,
            'status' => abs($diff) < 0.01 ? 'reconciled' : 'draft',
            'reconciled_by' => abs($diff) < 0.01 ? $actor->id : null,
            'reconciled_at' => abs($diff) < 0.01 ? now() : null,
        ]);
    }

    private function accountByCode(int $companyId, string $code): Account
    {
        return Account::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->firstOrFail();
    }
}
