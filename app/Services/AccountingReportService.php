<?php

namespace App\Services;

use App\Models\Account;
use App\Models\ClientInvoice;
use App\Models\JournalLine;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\VendorBill;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class AccountingReportService
{
    /**
     * @return array{rows: list<array<string, mixed>>, total_debit: float, total_credit: float, is_balanced: bool}
     */
    public function trialBalance(?string $asOfDate = null): array
    {
        $accounts = Account::query()->orderBy('code')->get();

        $sums = JournalLine::query()
            ->whereHas('journalEntry', function ($q) use ($asOfDate): void {
                $q->where('status', 'posted')
                    ->when($asOfDate, fn ($dq) => $dq->whereDate('entry_date', '<=', $asOfDate));
            })
            ->selectRaw('account_id, SUM(base_debit) as debits, SUM(base_credit) as credits')
            ->groupBy('account_id')
            ->get()
            ->keyBy('account_id');

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($accounts as $account) {
            $d = (float) ($sums->get($account->id)?->debits ?? 0);
            $c = (float) ($sums->get($account->id)?->credits ?? 0);
            if ($d == 0.0 && $c == 0.0) {
                continue;
            }

            $net = round($d - $c, 2);
            $debitBal = $net > 0 ? $net : 0.0;
            $creditBal = $net < 0 ? abs($net) : 0.0;

            $totalDebit += $debitBal;
            $totalCredit += $creditBal;

            $rows[] = [
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'debit' => $debitBal,
                'credit' => $creditBal,
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'is_balanced' => abs($totalDebit - $totalCredit) < 0.01,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profitAndLoss(?string $fromDate = null, ?string $toDate = null, ?int $projectId = null): array
    {
        $lines = JournalLine::query()
            ->with('account')
            ->whereHas('journalEntry', function ($q) use ($fromDate, $toDate): void {
                $q->where('status', 'posted')
                    ->when($fromDate, fn ($fq) => $fq->whereDate('entry_date', '>=', $fromDate))
                    ->when($toDate, fn ($tq) => $tq->whereDate('entry_date', '<=', $toDate));
            })
            ->when($projectId !== null, fn ($q) => $q->where('project_id', $projectId))
            ->get();

        $revenues = [];
        $expenses = [];
        $totalRev = 0.0;
        $totalExp = 0.0;

        foreach ($lines->groupBy('account_id') as $accountId => $group) {
            /** @var Account $account */
            $account = $group->first()->account;
            $d = (float) $group->sum('base_debit');
            $c = (float) $group->sum('base_credit');

            if ($account->type === 'revenue') {
                $amount = round($c - $d, 2);
                $totalRev += $amount;
                $revenues[] = ['code' => $account->code, 'name' => $account->name, 'amount' => $amount];
            } elseif ($account->type === 'expense') {
                $amount = round($d - $c, 2);
                $totalExp += $amount;
                $expenses[] = ['code' => $account->code, 'name' => $account->name, 'amount' => $amount];
            }
        }

        return [
            'project_id' => $projectId,
            'revenues' => $revenues,
            'expenses' => $expenses,
            'total_revenue' => round($totalRev, 2),
            'total_expense' => round($totalExp, 2),
            'net_profit' => round($totalRev - $totalExp, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function balanceSheet(?string $asOfDate = null): array
    {
        $tb = $this->trialBalance($asOfDate);
        $pnl = $this->profitAndLoss(null, $asOfDate);

        $assets = 0.0;
        $liabilities = 0.0;
        $equity = $pnl['net_profit'];

        foreach ($tb['rows'] as $row) {
            if ($row['type'] === 'asset') {
                $assets += $row['debit'] - $row['credit'];
            } elseif ($row['type'] === 'liability') {
                $liabilities += $row['credit'] - $row['debit'];
            } elseif ($row['type'] === 'equity') {
                $equity += $row['credit'] - $row['debit'];
            }
        }

        $totalAssets = round($assets, 2);
        $totalLiabEq = round($liabilities + $equity, 2);

        return [
            'total_assets' => $totalAssets,
            'total_liabilities' => round($liabilities, 2),
            'total_equity' => round($equity, 2),
            'total_liabilities_and_equity' => $totalLiabEq,
            'is_balanced' => abs($totalAssets - $totalLiabEq) < 0.01,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function agingReport(string $type = 'ap', ?string $asOfDate = null): array
    {
        $asOf = $asOfDate ? CarbonImmutable::parse($asOfDate) : CarbonImmutable::today();
        $buckets = ['0_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'over_90' => 0.0];

        $records = $type === 'ap'
            ? VendorBill::query()->whereIn('status', ['posted', 'partially_paid'])->get()
            : ClientInvoice::query()->whereIn('status', ['posted', 'partially_paid'])->get();

        foreach ($records as $record) {
            $outstanding = $type === 'ap'
                ? round((float) $record->net_payable - (float) $record->paid_amount, 2)
                : round((float) $record->net_receivable - (float) $record->received_amount, 2);

            if ($outstanding <= 0) {
                continue;
            }

            $days = max(0, (int) CarbonImmutable::instance($record->due_date)->diffInDays($asOf, false));

            if ($days <= 30) {
                $buckets['0_30'] += $outstanding;
            } elseif ($days <= 60) {
                $buckets['31_60'] += $outstanding;
            } elseif ($days <= 90) {
                $buckets['61_90'] += $outstanding;
            } else {
                $buckets['over_90'] += $outstanding;
            }
        }

        return [
            'type' => $type,
            'as_of' => $asOf->toDateString(),
            'buckets' => array_map(fn ($v) => round($v, 2), $buckets),
            'total_outstanding' => round(array_sum($buckets), 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function projectCashFlowAndProfitability(Project $project): array
    {
        $pnl = $this->profitAndLoss(null, null, $project->id);

        $cashIn = (float) ClientInvoice::query()->where('project_id', $project->id)->sum('received_amount');
        $cashOut = (float) VendorBill::query()->where('project_id', $project->id)->sum('paid_amount');

        $billedReceivable = (float) ClientInvoice::query()->where('project_id', $project->id)->sum('net_receivable');
        $billedPayable = (float) VendorBill::query()->where('project_id', $project->id)->sum('net_payable');

        $budget = ProjectBudget::query()->where('project_id', $project->id)->where('is_current', true)->with('lines')->first();
        $forecastOut = $budget ? (float) $budget->lines->sum('forecast_to_complete') : 0.0;
        $forecastIn = max(0.0, (float) $project->contract_value - $cashIn);

        return [
            'project_id' => $project->id,
            'profitability' => $pnl,
            'cash_flow' => [
                'actual_inflow' => round($cashIn, 2),
                'actual_outflow' => round($cashOut, 2),
                'net_cash_flow' => round($cashIn - $cashOut, 2),
                'open_receivables' => round(max(0.0, $billedReceivable - $cashIn), 2),
                'open_payables' => round(max(0.0, $billedPayable - $cashOut), 2),
                'forecast_inflow' => round($forecastIn, 2),
                'forecast_outflow' => round($forecastOut, 2),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function wipSchedule(): array
    {
        $projects = Project::query()->get();
        $rows = [];

        foreach ($projects as $project) {
            $pnl = $this->profitAndLoss(null, null, $project->id);
            $contractValue = (float) $project->contract_value;
            $pct = (float) $project->progress_percent;
            $earnedRevenue = round($contractValue * ($pct / 100), 2);
            $billedToDate = (float) ClientInvoice::query()->where('project_id', $project->id)->sum('gross_amount');

            $rows[] = [
                'project_id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'contract_value' => $contractValue,
                'progress_percent' => $pct,
                'earned_revenue' => $earnedRevenue,
                'billed_to_date' => round($billedToDate, 2),
                'wip_unbilled' => round($earnedRevenue - $billedToDate, 2),
                'actual_cost' => $pnl['total_expense'],
            ];
        }

        return $rows;
    }

    public function exportTrialBalanceXlsx(?string $asOfDate = null): string
    {
        $tb = $this->trialBalance($asOfDate);
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'trial-balance-' . uniqid() . '.xlsx';

        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Code', 'Account', 'Type', 'Debit', 'Credit']));

        foreach ($tb['rows'] as $row) {
            $writer->addRow(Row::fromValues([$row['code'], $row['name'], $row['type'], $row['debit'], $row['credit']]));
        }

        $writer->addRow(Row::fromValues(['', 'TOTAL', '', $tb['total_debit'], $tb['total_credit']]));
        $writer->close();

        return $path;
    }

    /**
     * Generate a minimal valid PDF 1.4 report file without external binary dependencies.
     *
     * @param  list<string>  $lines
     */
    public function exportSimplePdf(string $title, array $lines): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'report-' . uniqid() . '.pdf';
        $escape = fn (string $s): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);

        $stream = "BT\n/F1 14 Tf\n50 760 Td\n(" . $escape($title) . ") Tj\n/F1 10 Tf\n";
        $y = 735;
        foreach (array_slice($lines, 0, 45) as $line) {
            $stream .= "1 0 0 1 50 {$y} Tm\n(" . $escape($line) . ") Tj\n";
            $y -= 15;
        }
        $stream .= "ET";

        $objects = [
            "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n",
            "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n",
            "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj\n",
            "4 0 obj << /Length " . strlen($stream) . " >> stream\n{$stream}\nendstream endobj\n",
            "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        file_put_contents($path, $pdf);

        return $path;
    }
}
