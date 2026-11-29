<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payslip - {{ $payslip->employee?->full_name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1e293b; margin: 0; padding: 24px; }
        .title { font-size: 18px; font-weight: bold; color: #0f172a; }
        .muted { color: #64748b; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th { background: #0f172a; color: #fff; text-align: left; padding: 7px 8px; font-size: 11px; }
        td { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; }
        .right { text-align: right; }
        .net-box { background: #f0fdf4; border: 2px solid #16a34a; padding: 12px; text-align: right; font-size: 16px; font-weight: bold; color: #15803d; }
    </style>
</head>
<body>
    <table style="border-bottom: 2px solid #0f172a;">
        <tr>
            <td style="border:none;">
                <div class="title">{{ $payslip->payrollRun?->hotel?->name ?? 'Hotel MS' }}</div>
                <div class="muted">Official Employee Payslip (Nigeria Statutory PITA / Pension)</div>
            </td>
            <td style="border:none;" class="right">
                <strong>Period:</strong> {{ $payslip->payrollRun?->period_month }}/{{ $payslip->payrollRun?->period_year }}<br>
                <span class="muted">Status: {{ strtoupper($payslip->payrollRun?->status?->value ?? $payslip->payrollRun?->status ?? 'DRAFT') }}</span>
            </td>
        </tr>
    </table>

    <table>
        <tr>
            <td><strong>Employee:</strong> {{ $payslip->employee?->full_name }}</td>
            <td><strong>Department:</strong> {{ $payslip->employee?->department?->name ?? 'N/A' }}</td>
        </tr>
        <tr>
            <td><strong>Job Title:</strong> {{ $payslip->employee?->job_title }}</td>
            <td><strong>Bank / NUBAN:</strong> {{ $payslip->employee?->bank_name }} - {{ $payslip->employee?->bank_account_number }}</td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>Earnings &amp; Statutory Deductions</th>
                <th class="right">Amount (NGN)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Basic Salary</td>
                <td class="right">&#8358;{{ number_format((float) $payslip->basic_salary, 2) }}</td>
            </tr>
            <tr>
                <td>Allowances</td>
                <td class="right">&#8358;{{ number_format((float) $payslip->allowances, 2) }}</td>
            </tr>
            <tr>
                <td><strong>Gross Pay</strong></td>
                <td class="right"><strong>&#8358;{{ number_format((float) $payslip->gross_pay, 2) }}</strong></td>
            </tr>
            <tr>
                <td>PAYE Income Tax</td>
                <td class="right">-&#8358;{{ number_format((float) $payslip->paye_tax, 2) }}</td>
            </tr>
            <tr>
                <td>Employee Pension (8%)</td>
                <td class="right">-&#8358;{{ number_format((float) $payslip->pension_employee, 2) }}</td>
            </tr>
            <tr>
                <td>Other Deductions</td>
                <td class="right">-&#8358;{{ number_format((float) $payslip->other_deductions, 2) }}</td>
            </tr>
            <tr>
                <td class="muted">Employer Pension Contribution (Memo - 10%)</td>
                <td class="right muted">&#8358;{{ number_format((float) $payslip->pension_employer, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="net-box">
        NET TAKE-HOME PAY: &#8358;{{ number_format((float) $payslip->net_pay, 2) }}
    </div>
</body>
</html>

