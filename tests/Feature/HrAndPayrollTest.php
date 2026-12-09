<?php

use App\Models\CostActual;
use App\Models\CostCode;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\PayrollRun;
use App\Models\PayrollTaxRule;
use App\Models\Project;
use App\Models\Timesheet;
use App\Services\PayrollService;
use App\Support\Tenancy\TenantContext;

it('verifies GPS attendance, deduplicates offline sync, and flags expiring certifications', function () {
    ['company' => $company] = createCompanyWithUser('HR Co', 'HR');

    app(TenantContext::class)->runAs($company->id, function () use ($company): void {
        $svc = app(PayrollService::class);
        $project = Project::create([
            'code' => 'PRJ-GPS',
            'name' => 'Bole Tower',
            'latitude' => 9.005401,
            'longitude' => 38.763611,
        ]);

        $emp = Employee::create([
            'employee_number' => 'EMP-001',
            'full_name' => 'Abebe Bikila',
            'employment_type' => 'daily_labor',
            'daily_rate' => 500,
        ]);

        $cert = $emp->certifications()->create([
            'company_id' => $company->id,
            'skill_name' => 'Crane Operator License',
            'expiry_date' => now()->addDays(10)->toDateString(),
        ]);

        $flagged = $svc->checkExpiringCertifications(30);
        expect($flagged)->toBe(1)
            ->and($cert->fresh()->is_expiring_soon)->toBeTrue();

        // Within 500m of site -> gps_verified = true; duplicate client_sync_id is idempotent
        $att1 = $svc->recordAttendance($emp, $project, [
            'attendance_date' => '2026-12-09',
            'method' => 'offline_sync',
            'latitude' => 9.005500,
            'longitude' => 38.763700,
            'client_sync_id' => 'sync-uuid-1',
        ]);

        $att2 = $svc->recordAttendance($emp, $project, [
            'attendance_date' => '2026-12-09',
            'method' => 'offline_sync',
            'client_sync_id' => 'sync-uuid-1',
        ]);

        expect($att1->gps_verified)->toBeTrue()
            ->and($att2->id)->toBe($att1->id);
    });
});

it('runs Ethiopian payroll, posts labor cost by project to GL, generates payslip PDF, and keeps past runs immutable when tax rules change', function () {
    ['company' => $company, 'user' => $hr] = createCompanyWithUser('Pay Co', 'HR');

    app(TenantContext::class)->runAs($company->id, function () use ($hr): void {
        $svc = app(PayrollService::class);
        $labCode = CostCode::query()->where('code', '01-LAB')->firstOrFail();

        $projectA = Project::create(['code' => 'PRJ-A', 'name' => 'Project Alpha']);
        $projectB = Project::create(['code' => 'PRJ-B', 'name' => 'Project Beta']);

        // Basic salary = 15,000 ETB -> Ethiopian tax = (15000 * 0.35) - 1500 = 3,750 ETB
        // Employee pension (7%) = 1,050 ETB; Employer pension (11%) = 1,650 ETB
        $emp = Employee::create([
            'employee_number' => 'EMP-100',
            'full_name' => 'Dawit Tesfaye',
            'employment_type' => 'permanent',
            'basic_salary' => 15000,
            'hourly_rate' => 100,
        ]);

        // Active loan deducting 1,000 ETB/month
        $loan = EmployeeLoan::create([
            'employee_id' => $emp->id,
            'reference_number' => 'LN-001',
            'principal_amount' => 5000,
            'monthly_installment' => 1000,
            'remaining_balance' => 5000,
            'issued_date' => '2026-11-01',
        ]);

        // 80h on Project A, 80h on Project B (50/50 split)
        Timesheet::create([
            'employee_id' => $emp->id,
            'project_id' => $projectA->id,
            'cost_code_id' => $labCode->id,
            'work_date' => '2026-12-05',
            'regular_hours' => 80,
        ]);
        Timesheet::create([
            'employee_id' => $emp->id,
            'project_id' => $projectB->id,
            'cost_code_id' => $labCode->id,
            'work_date' => '2026-12-06',
            'regular_hours' => 80,
        ]);

        $run = $svc->runPayroll('2026-12', '2026-12-01', '2026-12-31', '2026-12-30', $hr);
        $slip = $run->payslips->first();

        expect((float) $slip->gross_pay)->toBe(15000.0)
            ->and((float) $slip->income_tax)->toBe(3750.0)
            ->and((float) $slip->employee_pension)->toBe(1050.0)
            ->and((float) $slip->employer_pension)->toBe(1650.0)
            ->and((float) $slip->loan_deduction)->toBe(1000.0)
            ->and((float) $slip->net_pay)->toBe(9200.0)
            ->and((float) $loan->fresh()->remaining_balance)->toBe(4000.0);

        $posted = $svc->postPayrollToGl($run, $hr);
        expect($posted->status)->toBe('posted')
            ->and($posted->journal_entry_id)->not->toBeNull();

        // Total employer cost = 15,000 + 1,650 = 16,650 -> split 50/50 = 8,325 each project
        $costA = (float) CostActual::query()->where('project_id', $projectA->id)->where('source_type', 'payroll')->sum('amount');
        $costB = (float) CostActual::query()->where('project_id', $projectB->id)->where('source_type', 'payroll')->sum('amount');
        expect($costA)->toBe(8325.0)
            ->and($costB)->toBe(8325.0);

        // Payslip PDF export
        $pdf = $svc->exportPayslipPdf($slip);
        expect(file_exists($pdf))->toBeTrue()
            ->and(str_starts_with((string) file_get_contents($pdf), '%PDF-1.4'))->toBeTrue();
        @unlink($pdf);

        // Mutate tax rules -> past run remains completely unchanged!
        $rule = PayrollTaxRule::query()->firstOrFail();
        $rule->update([
            'employee_pension_percent' => 9.00,
            'brackets' => [['min' => 0, 'max' => null, 'rate' => 50, 'deduction' => 0]],
        ]);

        $pastRun = PayrollRun::query()->findOrFail($run->id);
        expect((float) $pastRun->total_income_tax)->toBe(3750.0)
            ->and((float) $pastRun->total_employee_pension)->toBe(1050.0)
            ->and((float) $pastRun->tax_rule_snapshot['employee_pension_percent'])->toBe(7.0);
    });
});
