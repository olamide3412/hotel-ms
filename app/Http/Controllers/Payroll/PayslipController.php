<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use Barryvdh\DomPDF\Facade\Pdf;
use Inertia\Inertia;

class PayslipController extends Controller
{
    public function show(Payslip $payslip)
    {
        $payslip->load([
            'payrollRun.hotel',
            'payrollRun.runBy',
            'payrollRun.approvedBy',
            'employee.department',
        ]);

        return Inertia::render('Payroll/Payslips/Show', [
            'payslip' => $payslip,
        ]);
    }

    public function downloadPdf(Payslip $payslip)
    {
        $payslip->load([
            'payrollRun.hotel',
            'payrollRun.runBy',
            'payrollRun.approvedBy',
            'employee.department',
        ]);

        $pdf = Pdf::loadView('pdf.payslip', ['payslip' => $payslip])->setPaper('a4');
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $payslip->employee?->full_name ?? 'employee');

        return $pdf->download("Payslip-{$name}-{$payslip->id}.pdf");
    }
}
