<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Project;
use App\Models\Timesheet;
use App\Services\PayrollService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HrPayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payrollService,
    ) {}

    public function employees(): JsonResponse
    {
        Gate::authorize('viewAny', Employee::class);

        return ApiResponse::success(Employee::query()->with(['crew', 'certifications'])->orderBy('employee_number')->get());
    }

    public function storeEmployee(Request $request): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        $data = $request->validate([
            'employee_number' => ['required', 'string', 'max:32'],
            'full_name' => ['required', 'string', 'max:255'],
            'employment_type' => ['required', 'in:permanent,contract,daily_labor'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'crew_id' => ['nullable', 'integer', 'exists:crews,id'],
            'basic_salary' => ['sometimes', 'numeric', 'min:0'],
            'daily_rate' => ['sometimes', 'numeric', 'min:0'],
            'hourly_rate' => ['sometimes', 'numeric', 'min:0'],
        ]);

        return ApiResponse::success(Employee::create($data), 'Employee created.', 201);
    }

    public function syncAttendance(Request $request): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        $data = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'records.*.project_id' => ['required', 'integer', 'exists:projects,id'],
            'records.*.attendance_date' => ['required', 'date'],
            'records.*.hours_worked' => ['sometimes', 'numeric', 'min:0'],
            'records.*.overtime_hours' => ['sometimes', 'numeric', 'min:0'],
            'records.*.method' => ['sometimes', 'in:manual,qr,gps,offline_sync'],
            'records.*.latitude' => ['nullable', 'numeric'],
            'records.*.longitude' => ['nullable', 'numeric'],
            'records.*.client_sync_id' => ['nullable', 'string', 'max:64'],
        ]);

        $synced = [];
        foreach ($data['records'] as $row) {
            $emp = Employee::query()->findOrFail($row['employee_id']);
            $proj = Project::query()->findOrFail($row['project_id']);
            $synced[] = $this->payrollService->recordAttendance($emp, $proj, $row);
        }

        return ApiResponse::success($synced, 'Attendance synced.', 201);
    }

    public function storeTimesheet(Request $request): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'cost_code_id' => ['required', 'integer', 'exists:cost_codes,id'],
            'work_date' => ['required', 'date'],
            'regular_hours' => ['required', 'numeric', 'min:0'],
            'overtime_hours' => ['sometimes', 'numeric', 'min:0'],
        ]);

        return ApiResponse::success(Timesheet::create($data), 'Timesheet logged.', 201);
    }

    public function runPayroll(Request $request): JsonResponse
    {
        Gate::authorize('create', PayrollRun::class);

        $data = $request->validate([
            'period_name' => ['required', 'string', 'max:64'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date'],
            'pay_date' => ['required', 'date'],
        ]);

        $run = $this->payrollService->runPayroll(
            $data['period_name'],
            $data['period_start'],
            $data['period_end'],
            $data['pay_date'],
            $request->user(),
        );

        return ApiResponse::success($run, 'Payroll run generated.', 201);
    }

    public function postPayroll(Request $request, PayrollRun $payrollRun): JsonResponse
    {
        Gate::authorize('create', PayrollRun::class);

        $posted = $this->payrollService->postPayrollToGl($payrollRun, $request->user());

        return ApiResponse::success($posted, 'Payroll posted to GL.');
    }

    public function payslipPdf(Payslip $payslip): BinaryFileResponse
    {
        Gate::authorize('view', $payslip->payrollRun);

        $path = $this->payrollService->exportPayslipPdf($payslip);

        return response()->download($path, "payslip-{$payslip->id}.pdf")->deleteFileAfterSend(true);
    }

    public function storeLeave(Request $request): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'leave_type' => ['required', 'in:annual,sick,unpaid,emergency'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'days_count' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string'],
        ]);

        return ApiResponse::success(LeaveRequest::create($data), 'Leave request submitted.', 201);
    }
}
