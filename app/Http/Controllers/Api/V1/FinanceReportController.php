<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Project;
use App\Services\AccountingReportService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FinanceReportController extends Controller
{
    public function __construct(
        private readonly AccountingReportService $reports,
    ) {}

    public function trialBalance(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        return ApiResponse::success($this->reports->trialBalance($request->input('as_of')));
    }

    public function profitAndLoss(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        return ApiResponse::success($this->reports->profitAndLoss(
            $request->input('from'),
            $request->input('to'),
            $request->filled('project_id') ? $request->integer('project_id') : null,
        ));
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        return ApiResponse::success($this->reports->balanceSheet($request->input('as_of')));
    }

    public function aging(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        return ApiResponse::success($this->reports->agingReport(
            $request->input('type', 'ap'),
            $request->input('as_of'),
        ));
    }

    public function wip(): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        return ApiResponse::success($this->reports->wipSchedule());
    }

    public function projectCashFlow(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return ApiResponse::success($this->reports->projectCashFlowAndProfitability($project));
    }

    public function exportTrialBalance(Request $request): BinaryFileResponse
    {
        Gate::authorize('viewAny', Account::class);

        $format = $request->input('format', 'xlsx');
        if ($format === 'pdf') {
            $tb = $this->reports->trialBalance($request->input('as_of'));
            $lines = array_map(
                fn ($r) => "{$r['code']} {$r['name']} | Dr: {$r['debit']} | Cr: {$r['credit']}",
                $tb['rows']
            );
            $lines[] = "TOTAL | Dr: {$tb['total_debit']} | Cr: {$tb['total_credit']}";
            $path = $this->reports->exportSimplePdf('Trial Balance', $lines);

            return response()->download($path, 'trial-balance.pdf')->deleteFileAfterSend(true);
        }

        $path = $this->reports->exportTrialBalanceXlsx($request->input('as_of'));

        return response()->download($path, 'trial-balance.xlsx')->deleteFileAfterSend(true);
    }
}
