<?php

namespace App\Http\Controllers\Payroll;

use App\Actions\Payroll\ProcessPayrollRunAction;
use App\Actions\Payroll\RunPayrollAction;
use App\Enums\EmploymentStatusEnum;
use App\Enums\PayrollStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\PayrollRun;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PayrollRunController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $runs = PayrollRun::where('hotel_id', $hotel->id)
            ->with(['runBy', 'approvedBy'])
            ->withCount('payslips')
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->paginate(12)
            ->withQueryString();

        $currentYear = Carbon::now()->year;
        $allRuns = PayrollRun::where('hotel_id', $hotel->id)->get();
        $ytdPaid = number_format((float) $allRuns->where('period_year', $currentYear)
            ->where('status', PayrollStatusEnum::Paid)
            ->sum('total_net'), 2, '.', '');

        $stats = [
            'ytd_paid' => $ytdPaid,
            'ytd_paid_kobo' => (int) round(((float) $ytdPaid) * 100),
            'total_runs' => $allRuns->count(),
            'pending_approvals' => $allRuns->where('status', PayrollStatusEnum::Draft)->count(),
            'active_employees' => Employee::where('hotel_id', $hotel->id)
                ->where('employment_status', EmploymentStatusEnum::Active)
                ->count(),
        ];

        return Inertia::render('Payroll/Runs/Index', [
            'runs' => $runs,
            'stats' => $stats,
        ]);
    }

    public function create(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $activeEmployees = Employee::where('hotel_id', $hotel->id)
            ->where('employment_status', EmploymentStatusEnum::Active)
            ->with('department')
            ->orderBy('first_name')
            ->get();

        $currentMonth = (int) Carbon::now()->format('n');
        $currentYear = (int) Carbon::now()->format('Y');
        $estimatedGross = number_format((float) $activeEmployees->sum('base_salary'), 2, '.', '');

        return Inertia::render('Payroll/Runs/Create', [
            'activeEmployees' => $activeEmployees,
            'defaultMonth' => $currentMonth,
            'defaultYear' => $currentYear,
            'totalEstimatedGross' => $estimatedGross,
            'totalEstimatedGrossKobo' => (int) round(((float) $estimatedGross) * 100),
        ]);
    }

    public function store(Request $request, RunPayrollAction $action)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2020|max:2035',
            'notes' => 'nullable|string|max:500',
        ]);

        $run = $action->execute(
            hotel: $hotel,
            month: $validated['month'],
            year: $validated['year'],
            userId: auth()->id(),
            notes: $validated['notes'] ?? null
        );

        return redirect()->route('payroll.runs.show', $run->id)
            ->with('success', "Draft payroll run for {$run->period_label} generated with {$run->payslips()->count()} staff payslips.");
    }

    public function show(PayrollRun $run)
    {
        $run->load([
            'hotel',
            'runBy',
            'approvedBy',
            'payslips.employee.department',
        ]);

        return Inertia::render('Payroll/Runs/Show', [
            'payrollRun' => $run,
        ]);
    }

    public function approve(PayrollRun $run, ProcessPayrollRunAction $action)
    {
        $action->approve($run, auth()->id());

        return back()->with('success', "Payroll run for {$run->period_label} approved successfully.");
    }

    public function markPaid(PayrollRun $run, ProcessPayrollRunAction $action)
    {
        $action->markPaid($run, auth()->id());

        return back()->with('success', "Payroll run for {$run->period_label} marked as paid / disbursed.");
    }
}
