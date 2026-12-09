<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Attendance;
use App\Models\CostCode;
use App\Models\Employee;
use App\Models\EmployeeCertification;
use App\Models\EmployeeLoan;
use App\Models\PayrollRun;
use App\Models\PayrollTaxRule;
use App\Models\Payslip;
use App\Models\Project;
use App\Models\Timesheet;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PayrollService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PostingService $postingService,
        private readonly BudgetService $budgetService,
        private readonly AccountingReportService $reportService,
    ) {}

    public function recordAttendance(Employee $employee, Project $project, array $data): Attendance
    {
        if (! empty($data['client_sync_id'])) {
            $existing = Attendance::query()
                ->where('company_id', $employee->company_id)
                ->where('client_sync_id', $data['client_sync_id'])
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $gpsVerified = false;
        if (isset($data['latitude'], $data['longitude']) && $project->latitude !== null && $project->longitude !== null) {
            $distanceMeters = $this->haversineMeters(
                (float) $data['latitude'],
                (float) $data['longitude'],
                (float) $project->latitude,
                (float) $project->longitude,
            );
            $gpsVerified = $distanceMeters <= 500.0;
        }

        return Attendance::create([
            'company_id' => $employee->company_id,
            'employee_id' => $employee->id,
            'project_id' => $project->id,
            'attendance_date' => $data['attendance_date'],
            'check_in_at' => $data['check_in_at'] ?? null,
            'check_out_at' => $data['check_out_at'] ?? null,
            'hours_worked' => $data['hours_worked'] ?? 8,
            'overtime_hours' => $data['overtime_hours'] ?? 0,
            'method' => $data['method'] ?? 'manual',
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'gps_verified' => $gpsVerified,
            'client_sync_id' => $data['client_sync_id'] ?? null,
            'status' => $data['status'] ?? 'present',
        ]);
    }

    public function checkExpiringCertifications(int $withinDays = 30): int
    {
        $cutoff = now()->addDays($withinDays)->toDateString();

        return EmployeeCertification::query()
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $cutoff)
            ->update(['is_expiring_soon' => true]);
    }

    /**
     * Execute a payroll run, freezing the active Ethiopian tax/pension rules into tax_rule_snapshot.
     *
     * @param  array<int, float>  $allowancesByEmployee
     */
    public function runPayroll(
        string $periodName,
        string $startDate,
        string $endDate,
        string $payDate,
        User $actor,
        array $allowancesByEmployee = [],
    ): PayrollRun {
        $companyId = $this->tenantContext->getCompanyId() ?? $actor->company_id;
        $taxRule = PayrollTaxRule::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->latest('id')
            ->firstOrFail();

        $snapshot = [
            'rule_id' => $taxRule->id,
            'name' => $taxRule->name,
            'employee_pension_percent' => (float) $taxRule->employee_pension_percent,
            'employer_pension_percent' => (float) $taxRule->employer_pension_percent,
            'overtime_multiplier' => (float) $taxRule->overtime_multiplier,
            'brackets' => $taxRule->brackets,
        ];

        return DB::transaction(function () use ($companyId, $periodName, $startDate, $endDate, $payDate, $snapshot, $allowancesByEmployee): PayrollRun {
            $run = PayrollRun::create([
                'company_id' => $companyId,
                'run_number' => 'PAY-' . strtoupper(uniqid()),
                'period_name' => $periodName,
                'period_start' => $startDate,
                'period_end' => $endDate,
                'pay_date' => $payDate,
                'tax_rule_snapshot' => $snapshot,
                'status' => 'draft',
            ]);

            $employees = Employee::query()->where('status', 'active')->get();
            $laborCostCodeId = CostCode::query()->where('category', 'labor')->value('id');
            $fallbackProjectId = Project::query()->value('id');

            $totGross = 0.0;
            $totTax = 0.0;
            $totEmpPension = 0.0;
            $totEmprPension = 0.0;
            $totDed = 0.0;
            $totNet = 0.0;

            foreach ($employees as $employee) {
                $timesheets = Timesheet::query()
                    ->where('employee_id', $employee->id)
                    ->where('status', 'approved')
                    ->whereBetween('work_date', [$startDate, $endDate])
                    ->get();

                $attendances = Attendance::query()
                    ->where('employee_id', $employee->id)
                    ->where('status', 'present')
                    ->whereBetween('attendance_date', [$startDate, $endDate])
                    ->get();

                $basicPay = $employee->employment_type === 'daily_labor'
                    ? round((float) $attendances->count() * (float) $employee->daily_rate, 2)
                    : (float) $employee->basic_salary;

                $otHours = (float) $timesheets->sum('overtime_hours') ?: (float) $attendances->sum('overtime_hours');
                $hourlyRate = (float) ($employee->hourly_rate > 0 ? $employee->hourly_rate : ($basicPay / 160));
                $overtimePay = round($otHours * $hourlyRate * $snapshot['overtime_multiplier'], 2);
                $allowances = (float) ($allowancesByEmployee[$employee->id] ?? 0);

                $grossPay = round($basicPay + $overtimePay + $allowances, 2);
                if ($grossPay <= 0) {
                    continue;
                }

                $empPension = $employee->employment_type === 'daily_labor'
                    ? 0.0
                    : round($basicPay * ($snapshot['employee_pension_percent'] / 100), 2);
                $emprPension = $employee->employment_type === 'daily_labor'
                    ? 0.0
                    : round($basicPay * ($snapshot['employer_pension_percent'] / 100), 2);

                $taxable = $grossPay;
                $incomeTax = PayrollTaxRule::computeTaxFromSnapshot($taxable, $snapshot['brackets']);

                $loanDeduction = 0.0;
                $activeLoan = EmployeeLoan::query()
                    ->where('employee_id', $employee->id)
                    ->where('status', 'active')
                    ->where('remaining_balance', '>', 0)
                    ->first();

                if ($activeLoan) {
                    $loanDeduction = round(min((float) $activeLoan->monthly_installment, (float) $activeLoan->remaining_balance), 2);
                    $newBal = round((float) $activeLoan->remaining_balance - $loanDeduction, 2);
                    $activeLoan->update([
                        'remaining_balance' => $newBal,
                        'status' => $newBal <= 0 ? 'paid_off' : 'active',
                    ]);
                }

                $netPay = round($grossPay - $incomeTax - $empPension - $loanDeduction, 2);
                $totalEmployerCost = round($grossPay + $emprPension, 2);

                // Allocate labor cost across projects/cost codes from timesheets (or fallback)
                $breakdown = $this->buildCostBreakdown($timesheets, $totalEmployerCost, $fallbackProjectId, $laborCostCodeId);

                Payslip::create([
                    'company_id' => $companyId,
                    'payroll_run_id' => $run->id,
                    'employee_id' => $employee->id,
                    'project_id' => $breakdown[0]['project_id'] ?? $fallbackProjectId,
                    'basic_pay' => $basicPay,
                    'overtime_pay' => $overtimePay,
                    'allowances' => $allowances,
                    'gross_pay' => $grossPay,
                    'taxable_income' => $taxable,
                    'income_tax' => $incomeTax,
                    'employee_pension' => $empPension,
                    'employer_pension' => $emprPension,
                    'loan_deduction' => $loanDeduction,
                    'other_deductions' => 0,
                    'net_pay' => $netPay,
                    'project_cost_breakdown' => $breakdown,
                ]);

                $totGross += $grossPay;
                $totTax += $incomeTax;
                $totEmpPension += $empPension;
                $totEmprPension += $emprPension;
                $totDed += $incomeTax + $empPension + $loanDeduction;
                $totNet += $netPay;
            }

            $run->update([
                'total_gross' => round($totGross, 2),
                'total_income_tax' => round($totTax, 2),
                'total_employee_pension' => round($totEmpPension, 2),
                'total_employer_pension' => round($totEmprPension, 2),
                'total_deductions' => round($totDed, 2),
                'total_net_pay' => round($totNet, 2),
            ]);

            return $run->fresh('payslips.employee');
        });
    }

    public function postPayrollToGl(PayrollRun $run, User $actor): PayrollRun
    {
        if ($run->status === 'posted') {
            throw new InvalidArgumentException('Payroll run is already posted to GL.');
        }

        return DB::transaction(function () use ($run, $actor): PayrollRun {
            $run->loadMissing('payslips');

            $costAccount = Account::query()->where('code', '5000')->firstOrFail();
            $taxPayable = Account::query()->where('code', '2110')->firstOrFail();
            $apAccount = Account::query()->where('code', '2000')->firstOrFail();

            $debitBuckets = [];
            foreach ($run->payslips as $slip) {
                foreach ($slip->project_cost_breakdown ?? [] as $row) {
                    $key = ($row['project_id'] ?? 0) . ':' . ($row['cost_code_id'] ?? 0);
                    if (! isset($debitBuckets[$key])) {
                        $debitBuckets[$key] = [
                            'project_id' => $row['project_id'],
                            'cost_code_id' => $row['cost_code_id'],
                            'amount' => 0.0,
                        ];
                    }
                    $debitBuckets[$key]['amount'] += (float) $row['amount'];
                }
            }

            $lines = [];
            $totalDebits = 0.0;

            foreach ($debitBuckets as $bucket) {
                $amt = round($bucket['amount'], 2);
                if ($amt <= 0) {
                    continue;
                }
                $totalDebits += $amt;
                $lines[] = [
                    'account_id' => $costAccount->id,
                    'project_id' => $bucket['project_id'],
                    'cost_code_id' => $bucket['cost_code_id'],
                    'debit' => $amt,
                    'description' => "Payroll {$run->run_number} labor cost",
                ];

                $project = Project::query()->find($bucket['project_id']);
                if ($project) {
                    $this->budgetService->postActual($project, $actor, [
                        'cost_code_id' => $bucket['cost_code_id'],
                        'source_type' => 'payroll',
                        'reference_number' => $run->run_number,
                        'description' => "Payroll {$run->period_name}",
                        'amount' => $amt,
                        'incurred_date' => $run->pay_date->toDateString(),
                    ]);
                }
            }

            $taxAmt = round((float) $run->total_income_tax, 2);
            if ($taxAmt > 0) {
                $lines[] = [
                    'account_id' => $taxPayable->id,
                    'credit' => $taxAmt,
                    'description' => "Payroll {$run->run_number} income tax payable",
                ];
            }

            $remainingCredit = round($totalDebits - $taxAmt, 2);
            if ($remainingCredit > 0) {
                $lines[] = [
                    'account_id' => $apAccount->id,
                    'credit' => $remainingCredit,
                    'description' => "Payroll {$run->run_number} net salaries & pension payable",
                ];
            }

            $je = $this->postingService->postJournal([
                'entry_date' => $run->pay_date->toDateString(),
                'description' => "Payroll Run {$run->run_number} ({$run->period_name})",
                'currency' => 'ETB',
                'reference_type' => PayrollRun::class,
                'reference_id' => $run->id,
            ], $lines, $actor);

            $run->update([
                'status' => 'posted',
                'journal_entry_id' => $je->id,
            ]);

            return $run->fresh(['journalEntry.lines', 'payslips']);
        });
    }

    public function exportPayslipPdf(Payslip $payslip): string
    {
        $payslip->loadMissing(['employee', 'payrollRun']);

        $lines = [
            "Employee: {$payslip->employee->full_name} ({$payslip->employee->employee_number})",
            "Period: {$payslip->payrollRun->period_name} | Run: {$payslip->payrollRun->run_number}",
            "Basic Pay: ETB {$payslip->basic_pay}",
            "Overtime Pay: ETB {$payslip->overtime_pay}",
            "Allowances: ETB {$payslip->allowances}",
            "Gross Pay: ETB {$payslip->gross_pay}",
            "Income Tax: ETB {$payslip->income_tax}",
            "Employee Pension: ETB {$payslip->employee_pension}",
            "Loan Deduction: ETB {$payslip->loan_deduction}",
            "Net Pay: ETB {$payslip->net_pay}",
        ];

        return $this->reportService->exportSimplePdf("Payslip - {$payslip->employee->full_name}", $lines);
    }

    /**
     * @return list<array{project_id: int|null, cost_code_id: int|null, amount: float}>
     */
    private function buildCostBreakdown($timesheets, float $totalCost, ?int $fallbackProjectId, ?int $laborCostCodeId): array
    {
        if ($timesheets->isEmpty()) {
            return [[
                'project_id' => $fallbackProjectId,
                'cost_code_id' => $laborCostCodeId,
                'amount' => $totalCost,
            ]];
        }

        $totalHours = (float) $timesheets->sum(fn ($t) => (float) $t->regular_hours + (float) $t->overtime_hours);
        if ($totalHours <= 0) {
            return [[
                'project_id' => $timesheets->first()->project_id,
                'cost_code_id' => $timesheets->first()->cost_code_id,
                'amount' => $totalCost,
            ]];
        }

        $grouped = $timesheets->groupBy(fn ($t) => $t->project_id . ':' . $t->cost_code_id);
        $rows = [];
        $allocated = 0.0;
        $keys = $grouped->keys()->all();
        $lastKey = end($keys);

        foreach ($grouped as $key => $group) {
            $hrs = (float) $group->sum(fn ($t) => (float) $t->regular_hours + (float) $t->overtime_hours);
            $amt = $key === $lastKey
                ? round($totalCost - $allocated, 2)
                : round($totalCost * ($hrs / $totalHours), 2);
            $allocated += $amt;

            $rows[] = [
                'project_id' => $group->first()->project_id,
                'cost_code_id' => $group->first()->cost_code_id,
                'amount' => $amt,
            ];
        }

        return $rows;
    }

    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
    }
}
