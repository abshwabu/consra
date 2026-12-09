<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\FiscalPeriod;
use App\Models\Project;
use App\Models\VendorBill;
use App\Services\PostingService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccountingController extends Controller
{
    public function __construct(
        private readonly PostingService $postingService,
    ) {}

    public function accounts(): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        return ApiResponse::success(Account::query()->orderBy('code')->get());
    }

    public function closePeriod(Request $request, FiscalPeriod $fiscalPeriod): JsonResponse
    {
        Gate::authorize('create', Account::class);

        $fiscalPeriod->update([
            'status' => 'closed',
            'closed_by' => $request->user()->id,
            'closed_at' => now(),
        ]);

        return ApiResponse::success($fiscalPeriod->fresh(), 'Fiscal period closed.');
    }

    public function postJournal(Request $request): JsonResponse
    {
        Gate::authorize('create', Account::class);

        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'exchange_rate' => ['sometimes', 'numeric', 'gt:0'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'lines.*.debit' => ['sometimes', 'numeric', 'min:0'],
            'lines.*.credit' => ['sometimes', 'numeric', 'min:0'],
            'lines.*.project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'lines.*.cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
        ]);

        $entry = $this->postingService->postJournal($data, $data['lines'], $request->user());

        return ApiResponse::success($entry, 'Journal entry posted.', 201);
    }

    public function storeVendorBill(Request $request): JsonResponse
    {
        Gate::authorize('create', VendorBill::class);

        $data = $request->validate([
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'cost_code_id' => ['required', 'integer', 'exists:cost_codes,id'],
            'vendor_name' => ['required', 'string', 'max:255'],
            'bill_number' => ['required', 'string', 'max:64'],
            'bill_date' => ['required', 'date'],
            'due_date' => ['required', 'date'],
            'subtotal' => ['required', 'numeric', 'gt:0'],
            'vat_rate' => ['sometimes', 'numeric', 'min:0'],
            'withholding_rate' => ['sometimes', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'exchange_rate' => ['sometimes', 'numeric', 'gt:0'],
        ]);

        $bill = VendorBill::create($data);
        $posted = $this->postingService->postVendorBill($bill, $request->user());

        return ApiResponse::success($posted, 'Vendor bill posted.', 201);
    }

    public function payVendorBill(Request $request, VendorBill $vendorBill): JsonResponse
    {
        Gate::authorize('update', $vendorBill);

        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_date' => ['required', 'date'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $bank = BankAccount::query()->findOrFail($data['bank_account_id']);
        $payment = $this->postingService->postVendorPayment(
            $vendorBill,
            $bank,
            (float) $data['amount'],
            $data['payment_date'],
            $request->user(),
            isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : null,
        );

        return ApiResponse::success($payment, 'Vendor payment posted.', 201);
    }

    public function storeIpc(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', ClientInvoice::class);

        $data = $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'measured_percent' => ['required', 'numeric', 'gt:0', 'max:100'],
            'retention_percent' => ['sometimes', 'numeric', 'min:0', 'max:50'],
            'advance_recovery_amount' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $client = Client::query()->findOrFail($data['client_id']);
        $invoice = $this->postingService->createIpcFromProgress(
            $project,
            $client,
            (float) $data['measured_percent'],
            (float) ($data['retention_percent'] ?? 10),
            (float) ($data['advance_recovery_amount'] ?? 0),
            $request->user(),
        );

        return ApiResponse::success($invoice, 'IPC invoice posted.', 201);
    }
}
