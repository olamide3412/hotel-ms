<?php

use App\Actions\Payroll\ComputeTaxAndPensionAction;
use App\Actions\Payroll\ProcessPayrollRunAction;
use App\Actions\Payroll\RunPayrollAction;
use App\Enums\PayrollStatusEnum;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\User;
use Database\Seeders\HotelSeeder;
use Database\Seeders\HrSeeder;
use Database\Seeders\PayrollSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(HrSeeder::class);
    $this->seed(PayrollSeeder::class);
});

test('computes statutory PAYE tax and pension accurately against Nigerian benchmarks', function () {
    $action = app(ComputeTaxAndPensionAction::class);

    // Benchmark: ₦100,000 gross per month
    $computed = $action->execute('100000.00');

    // 1. Pension Reform Act: 8% employee, 10% employer
    expect($computed['pension_employee'])->toBe('8000.00'); // ₦8,000
    expect($computed['pension_employer'])->toBe('10000.00'); // ₦10,000
    expect($computed['pension_employee_kobo'])->toBe(800000);
    expect($computed['pension_employer_kobo'])->toBe(1000000);

    // 2. CRA Relief: Higher of (₦16,666.67 or 1% = ₦1,000) + 20% (₦20,000) = ₦36,666.67
    expect($computed['cra_relief'])->toBe('36666.67');
    expect($computed['cra_relief_kobo'])->toBe(3666667);

    // 3. Taxable base = Gross - (CRA + Employee Pension) = 100,000 - 44,666.67 = 55,333.33
    expect($computed['taxable_income'])->toBe('55333.33');
    expect($computed['taxable_income_kobo'])->toBe(5533333);

    // 4. PAYE: Band 1 (25k @ 7% = 1,750), Band 2 (25k @ 11% = 2,750), Band 3 (5,333.33 @ 15% = 800) -> 5,300
    expect($computed['paye'])->toBe('5300.00');
    expect($computed['paye_kobo'])->toBe(530000);

    // 5. Net Salary = 100,000 - (5,300 + 8,000) = ₦86,700
    expect($computed['net'])->toBe('86700.00');
    expect($computed['net_kobo'])->toBe(8670000);
});

test('creates draft payroll run enrolling active staff and calculating aggregate totals', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $hotel = Hotel::first();

    $action = app(RunPayrollAction::class);

    // Run for next year to avoid unique constraint collision with seeded run
    $run = $action->execute(
        hotel: $hotel,
        month: 11,
        year: 2027,
        userId: $admin->id,
        notes: 'End of year staff payroll run'
    );

    expect($run->status)->toBe(PayrollStatusEnum::Draft);
    expect((float) $run->total_gross)->toBeGreaterThan(0);
    expect((float) $run->total_net)->toBeGreaterThan(0);
    expect((float) $run->total_deductions)->toBeGreaterThan(0);
    expect($run->total_gross_kobo)->toBeGreaterThan(0);
    expect($run->payslips)->not->toBeEmpty();

    $activeStaffCount = Employee::where('hotel_id', $hotel->id)
        ->where('employment_status', 'active')
        ->count();

    expect($run->payslips)->toHaveCount($activeStaffCount);
});

test('transitions payroll run through approval and payment states', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $hotel = Hotel::first();

    $runAction = app(RunPayrollAction::class);
    $processAction = app(ProcessPayrollRunAction::class);

    $run = $runAction->execute(
        hotel: $hotel,
        month: 12,
        year: 2027,
        userId: $admin->id
    );

    expect($run->status)->toBe(PayrollStatusEnum::Draft);

    // Approve
    $approvedRun = $processAction->approve($run, $admin->id);
    expect($approvedRun->status)->toBe(PayrollStatusEnum::Approved);
    expect($approvedRun->approved_by)->toBe($admin->id);
    expect($approvedRun->approved_at)->not->toBeNull();

    // Mark Paid
    $paidRun = $processAction->markPaid($approvedRun, $admin->id);
    expect($paidRun->status)->toBe(PayrollStatusEnum::Paid);
    expect($paidRun->paid_at)->not->toBeNull();
});

test('renders payroll web endpoints, run details, and printable payslip view', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $run = PayrollRun::first();
    expect($run)->not->toBeNull();

    $payslip = Payslip::first();
    expect($payslip)->not->toBeNull();

    $this->get(route('payroll.runs.index'))->assertOk();
    $this->get(route('payroll.runs.create'))->assertOk();
    $this->get(route('payroll.runs.show', $run->id))->assertOk();
    $this->get(route('payroll.payslips.show', $payslip->id))->assertOk();
    $this->get(route('payroll.settings.index'))->assertOk();
});
