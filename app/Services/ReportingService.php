<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Attachment;
use App\Models\ClientInvoice;
use App\Models\DailySiteReport;
use App\Models\Document;
use App\Models\JournalLine;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\ProjectRisk;
use App\Models\SavedReport;
use App\Models\TaskAssignment;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\WbsItem;
use App\Notifications\ScheduledReportNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class ReportingService
{
    public function __construct(
        private readonly AccountingReportService $accountingReportService,
        private readonly WorkloadService $workloadService,
    ) {}

    /**
     * Earned Value Management (EVM) metrics reconciling with schedule (PV, EV) and GL ledger (AC).
     *
     * @return array<string, mixed>
     */
    public function earnedValue(Project $project, ?string $asOfDate = null): array
    {
        $asOf = $asOfDate ? CarbonImmutable::parse($asOfDate)->endOfDay() : CarbonImmutable::now()->endOfDay();

        $currentBudget = ProjectBudget::query()
            ->where('project_id', $project->id)
            ->where('is_current', true)
            ->first();

        $bac = (float) ($currentBudget?->total_budget ?? $project->contract_value ?? 0);

        $plannedRatio = $this->calculatePlannedRatio($project, $asOf);
        $pv = round($bac * $plannedRatio, 2);

        $actualProgress = $this->calculateActualProgressPercent($project);
        $ev = round($bac * ($actualProgress / 100), 2);

        // Actual Cost (AC) strictly from posted General Ledger expense lines for this project.
        $ac = $this->ledgerActualCost($project->id, $asOf);

        $cv = round($ev - $ac, 2);
        $sv = round($ev - $pv, 2);
        $cpi = $ac > 0 ? round($ev / $ac, 4) : ($ev > 0 ? 1.0 : 0.0);
        $spi = $pv > 0 ? round($ev / $pv, 4) : ($ev > 0 ? 1.0 : 0.0);
        $eac = $cpi > 0 ? round($bac / $cpi, 2) : round($bac, 2);
        $etc = round(max(0.0, $eac - $ac), 2);
        $vac = round($bac - $eac, 2);

        return [
            'project_id' => $project->id,
            'as_of_date' => $asOf->toDateString(),
            'bac' => round($bac, 2),
            'planned_percent' => round($plannedRatio * 100, 2),
            'actual_percent' => round($actualProgress, 2),
            'pv' => $pv,
            'ev' => $ev,
            'ac' => $ac,
            'cv' => $cv,
            'sv' => $sv,
            'cpi' => $cpi,
            'spi' => $spi,
            'eac' => $eac,
            'etc' => $etc,
            'vac' => $vac,
            's_curve' => $this->sCurve($project, $bac, $asOf),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function projectHealth(Project $project, ?string $asOfDate = null): array
    {
        $evm = $this->earnedValue($project, $asOfDate);

        $scheduleRag = $this->ragFromIndex((float) $evm['spi']);
        $costRag = $this->ragFromIndex((float) $evm['cpi']);
        $overallRag = ($scheduleRag === 'red' || $costRag === 'red')
            ? 'red'
            : (($scheduleRag === 'amber' || $costRag === 'amber') ? 'amber' : 'green');

        $upcomingMilestones = WbsItem::query()
            ->where('project_id', $project->id)
            ->where('node_type', WbsItem::TYPE_MILESTONE)
            ->whereNotIn('status', ['done', 'completed', 'cancelled'])
            ->orderBy('planned_end_date')
            ->limit(10)
            ->get(['id', 'code', 'title', 'planned_end_date', 'status', 'progress_percent']);

        $risks = ProjectRisk::query()
            ->where('project_id', $project->id)
            ->whereNotIn('status', ['closed'])
            ->orderByDesc('risk_score')
            ->limit(10)
            ->get(['id', 'risk_code', 'title', 'category', 'probability', 'impact', 'risk_score', 'severity', 'status']);

        return [
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'status' => $project->status,
                'progress_percent' => (float) $project->progress_percent,
            ],
            'indicators' => [
                'schedule' => $scheduleRag,
                'cost' => $costRag,
                'overall' => $overallRag,
            ],
            'evm' => $evm,
            'upcoming_milestones' => $upcomingMilestones,
            'top_risks' => $risks,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function executiveDashboard(): array
    {
        $projects = Project::query()->orderBy('code')->get();

        $cashAccountIds = Account::query()
            ->whereIn('code', ['1010', '1020'])
            ->pluck('id');

        $cashSums = JournalLine::query()
            ->whereIn('account_id', $cashAccountIds)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->selectRaw('COALESCE(SUM(base_debit), 0) - COALESCE(SUM(base_credit), 0) as balance')
            ->value('balance');

        $receivables = (float) ClientInvoice::query()
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->selectRaw('COALESCE(SUM(net_receivable - received_amount), 0) as open_ar')
            ->value('open_ar');

        $payables = (float) VendorBill::query()
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->selectRaw('COALESCE(SUM(net_payable - paid_amount), 0) as open_ap')
            ->value('open_ap');

        $ranking = $projects->map(function (Project $project): array {
            $pnl = $this->accountingReportService->profitAndLoss(null, null, $project->id);
            $evm = $this->earnedValue($project);

            return [
                'project_id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'status' => $project->status,
                'progress_percent' => (float) $project->progress_percent,
                'revenue' => $pnl['total_revenue'],
                'expenses' => $pnl['total_expense'],
                'net_profit' => $pnl['net_profit'],
                'cpi' => $evm['cpi'],
                'spi' => $evm['spi'],
            ];
        })->sortByDesc('net_profit')->values();

        return [
            'cash_position' => round((float) $cashSums, 2),
            'accounts_receivable' => round($receivables, 2),
            'accounts_payable' => round($payables, 2),
            'project_count' => $projects->count(),
            'profitability_ranking' => $ranking,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function accountabilityReport(?int $projectId = null): Collection
    {
        $base = $this->workloadService->summary($projectId);

        $completedByUser = TaskAssignment::query()
            ->with('wbsItem')
            ->where('assignee_type', User::class)
            ->where('is_active', true)
            ->when($projectId !== null, fn ($q) => $q->whereHas('wbsItem', fn ($wq) => $wq->where('project_id', $projectId)))
            ->get()
            ->groupBy('assignee_id');

        return $base->map(function (array $row) use ($completedByUser): array {
            $tasks = $completedByUser->get($row['user_id'], collect())
                ->pluck('wbsItem')
                ->filter()
                ->unique('id');
            $total = $tasks->count();
            $completed = $tasks->whereIn('status', ['done', 'completed'])->count();

            return [
                ...$row,
                'completed_tasks_count' => $completed,
                'completion_rate' => $total > 0 ? round(($completed / $total) * 100, 2) : 0.0,
            ];
        });
    }

    /**
     * Strictly whitelisted read-only client portal payload.
     *
     * @return array<string, mixed>
     */
    public function clientPortal(Project $project): array
    {
        $reportIds = DailySiteReport::query()
            ->where('project_id', $project->id)
            ->pluck('id');

        $photos = Attachment::query()
            ->where(function ($q) use ($project, $reportIds): void {
                $q->where(fn ($p) => $p->where('attachable_type', Project::class)->where('attachable_id', $project->id))
                    ->orWhere(fn ($r) => $r->where('attachable_type', DailySiteReport::class)->whereIn('attachable_id', $reportIds));
            })
            ->where('mime_type', 'like', 'image/%')
            ->latest()
            ->get()
            ->map(fn (Attachment $att) => [
                'id' => $att->id,
                'original_name' => $att->original_name,
                'url' => $att->url(),
                'created_at' => $att->created_at?->toDateString(),
            ])
            ->values();

        $invoices = ClientInvoice::query()
            ->where('project_id', $project->id)
            ->orderByDesc('invoice_date')
            ->get()
            ->map(fn (ClientInvoice $inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'invoice_date' => $inv->invoice_date?->toDateString(),
                'due_date' => $inv->due_date?->toDateString(),
                'net_receivable' => (float) $inv->net_receivable,
                'received_amount' => (float) $inv->received_amount,
                'currency' => $inv->currency,
                'status' => $inv->status,
            ])
            ->values();

        $documents = Document::query()
            ->with('folder.permissions')
            ->where('project_id', $project->id)
            ->get()
            ->filter(function (Document $doc): bool {
                if ($doc->folder === null) {
                    return true;
                }
                $perms = $doc->folder->permissions;
                if ($perms->isEmpty()) {
                    return true;
                }

                return $perms->where('role_name', 'Client')->contains('can_view', true);
            })
            ->map(fn (Document $doc) => [
                'id' => $doc->id,
                'document_number' => $doc->document_number,
                'title' => $doc->title,
                'category' => $doc->category,
                'current_version_number' => $doc->current_version_number,
            ])
            ->values();

        return [
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'status' => $project->status,
                'site_location' => $project->site_location,
                'planned_start_date' => $project->planned_start_date?->toDateString(),
                'planned_end_date' => $project->planned_end_date?->toDateString(),
                'progress_percent' => (float) $project->progress_percent,
            ],
            'photos' => $photos,
            'invoices' => $invoices,
            'documents' => $documents,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function generateReportData(SavedReport $report): array
    {
        $filters = $report->filters ?? [];
        $projectId = isset($filters['project_id']) ? (int) $filters['project_id'] : null;

        return match ($report->report_type) {
            'project_health' => $projectId ? $this->projectHealth(Project::findOrFail($projectId)) : [],
            'evm' => $projectId ? $this->earnedValue(Project::findOrFail($projectId), $filters['as_of_date'] ?? null) : [],
            'executive' => $this->executiveDashboard(),
            'accountability' => ['rows' => $this->accountabilityReport($projectId)->all()],
            'risk_register' => [
                'rows' => ProjectRisk::query()
                    ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
                    ->orderByDesc('risk_score')
                    ->get()
                    ->toArray(),
            ],
            default => [],
        };
    }

    public function exportReportFile(SavedReport $report): string
    {
        $data = $this->generateReportData($report);
        $dir = "companies/{$report->company_id}/reports";
        Storage::disk('local')->makeDirectory($dir);

        if ($report->format === 'xlsx') {
            $path = Storage::disk('local')->path("{$dir}/report-{$report->id}.xlsx");
            $writer = new Writer();
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues(['Report', $report->name, 'Type', $report->report_type]));
            foreach ($data as $key => $value) {
                $writer->addRow(Row::fromValues([
                    (string) $key,
                    is_scalar($value) ? (string) $value : json_encode($value),
                ]));
            }
            $writer->close();

            return $path;
        }

        $html = '<h1>' . e($report->name) . '</h1>'
            . '<p>Type: ' . e($report->report_type) . ' | Generated: ' . now()->toDateTimeString() . '</p>'
            . '<pre>' . e(json_encode($data, JSON_PRETTY_PRINT)) . '</pre>';

        $path = Storage::disk('local')->path("{$dir}/report-{$report->id}.pdf");
        Pdf::loadHTML($html)->save($path);

        return $path;
    }

    public function runScheduledReports(?int $companyId = null): int
    {
        $reports = SavedReport::query()
            ->withoutGlobalScopes()
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->where('is_active', true)
            ->where('schedule_frequency', '!=', 'none')
            ->where(function ($q): void {
                $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', now());
            })
            ->get();

        $sent = 0;

        foreach ($reports as $report) {
            $filePath = $this->exportReportFile($report);
            $recipients = $report->recipients ?? [];

            foreach ($recipients as $email) {
                Notification::route('mail', $email)
                    ->notify(new ScheduledReportNotification($report, $filePath));
                $sent++;
            }

            $nextRun = match ($report->schedule_frequency) {
                'daily' => now()->addDay(),
                'weekly' => now()->addWeek(),
                'monthly' => now()->addMonth(),
                default => null,
            };

            $report->update([
                'last_run_at' => now(),
                'next_run_at' => $nextRun,
            ]);
        }

        return $sent;
    }

    private function calculatePlannedRatio(Project $project, CarbonImmutable $asOf): float
    {
        $tasks = WbsItem::query()
            ->where('project_id', $project->id)
            ->whereIn('node_type', [WbsItem::TYPE_TASK, WbsItem::TYPE_MILESTONE])
            ->get();

        if ($tasks->isNotEmpty()) {
            $totalWeight = 0.0;
            $plannedWeighted = 0.0;

            foreach ($tasks as $task) {
                $weight = (float) ($task->budget_amount > 0 ? $task->budget_amount : ($task->effort_hours > 0 ? $task->effort_hours : 1));
                $start = $task->planned_start_date ? CarbonImmutable::parse($task->planned_start_date)->startOfDay() : null;
                $end = $task->planned_end_date ? CarbonImmutable::parse($task->planned_end_date)->endOfDay() : null;

                $fraction = $this->dateRangeFraction($start, $end, $asOf);
                $totalWeight += $weight;
                $plannedWeighted += ($weight * $fraction);
            }

            return $totalWeight > 0 ? ($plannedWeighted / $totalWeight) : 0.0;
        }

        $start = $project->planned_start_date ? CarbonImmutable::parse($project->planned_start_date)->startOfDay() : null;
        $end = $project->planned_end_date ? CarbonImmutable::parse($project->planned_end_date)->endOfDay() : null;

        return $this->dateRangeFraction($start, $end, $asOf);
    }

    private function dateRangeFraction(?CarbonImmutable $start, ?CarbonImmutable $end, CarbonImmutable $asOf): float
    {
        if ($start === null || $end === null) {
            return 0.0;
        }

        if ($asOf->lt($start)) {
            return 0.0;
        }

        if ($asOf->gte($end)) {
            return 1.0;
        }

        $totalSeconds = max(1, $end->timestamp - $start->timestamp);
        $elapsedSeconds = max(0, $asOf->timestamp - $start->timestamp);

        return min(1.0, max(0.0, $elapsedSeconds / $totalSeconds));
    }

    private function calculateActualProgressPercent(Project $project): float
    {
        $tasks = WbsItem::query()
            ->where('project_id', $project->id)
            ->whereIn('node_type', [WbsItem::TYPE_TASK, WbsItem::TYPE_MILESTONE])
            ->get();

        if ($tasks->isNotEmpty()) {
            $totalWeight = 0.0;
            $completedWeighted = 0.0;

            foreach ($tasks as $task) {
                $weight = (float) ($task->budget_amount > 0 ? $task->budget_amount : ($task->effort_hours > 0 ? $task->effort_hours : 1));
                $totalWeight += $weight;
                $completedWeighted += ($weight * ((float) $task->progress_percent / 100));
            }

            if ($totalWeight > 0) {
                return round(($completedWeighted / $totalWeight) * 100, 2);
            }
        }

        return (float) $project->progress_percent;
    }

    private function ledgerActualCost(int $projectId, CarbonImmutable $asOf): float
    {
        $net = JournalLine::query()
            ->where('project_id', $projectId)
            ->whereHas('account', fn ($q) => $q->where('type', 'expense'))
            ->whereHas('journalEntry', function ($q) use ($asOf): void {
                $q->where('status', 'posted')
                    ->whereDate('entry_date', '<=', $asOf->toDateString());
            })
            ->selectRaw('COALESCE(SUM(base_debit), 0) - COALESCE(SUM(base_credit), 0) as net_cost')
            ->value('net_cost');

        return round((float) $net, 2);
    }

    /**
     * @return list<array{period: string, pv: float, ev: float, ac: float}>
     */
    private function sCurve(Project $project, float $bac, CarbonImmutable $asOf): array
    {
        $start = $project->planned_start_date
            ? CarbonImmutable::parse($project->planned_start_date)->startOfMonth()
            : $asOf->subMonths(2)->startOfMonth();
        $end = $project->planned_end_date
            ? CarbonImmutable::parse($project->planned_end_date)->endOfMonth()
            : $asOf->endOfMonth();

        if ($end->lt($start)) {
            $end = $start->endOfMonth();
        }

        $points = [];
        $cursor = $start;
        $actualProgress = $this->calculateActualProgressPercent($project);

        while ($cursor->lte($end) && count($points) < 24) {
            $periodEnd = $cursor->endOfMonth();
            $pv = round($bac * $this->calculatePlannedRatio($project, $periodEnd), 2);
            $isFuture = $cursor->startOfMonth()->gt($asOf);

            $points[] = [
                'period' => $cursor->format('Y-m'),
                'pv' => $pv,
                'ev' => $isFuture ? null : round($bac * ($actualProgress / 100), 2),
                'ac' => $isFuture ? null : $this->ledgerActualCost($project->id, $periodEnd->min($asOf)),
            ];

            $cursor = $cursor->addMonth();
        }

        return $points;
    }

    private function ragFromIndex(float $index): string
    {
        if ($index >= 0.95) {
            return 'green';
        }
        if ($index >= 0.85) {
            return 'amber';
        }

        return 'red';
    }
}
