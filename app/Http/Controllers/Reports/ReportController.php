<?php

namespace App\Http\Controllers\Reports;

use App\Actions\Reports\GenerateDailyRevenueReportAction;
use App\Actions\Reports\GenerateOccupancyReportAction;
use App\Enums\ExpenseCategoryEnum;
use App\Enums\FolioItemSourceEnum;
use App\Enums\HotelFeatureEnum;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\FolioItem;
use App\Models\Hotel;
use App\Models\Log;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function dailyRevenue(Request $request, GenerateDailyRevenueReportAction $action)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $date = $request->query('date', Carbon::today()->toDateString());
        $staffId = $request->filled('staff_id') ? (int) $request->query('staff_id') : null;

        // Scope selectable staff list to the active hotel branch
        $staffMembers = User::where('current_hotel_id', $hotel->id)
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        if ($staffId && ! $staffMembers->contains('id', $staffId)) {
            $staffId = null;
        }

        $reportData = $action->execute($hotel, $date, $staffId);

        return Inertia::render('Reports/DailyRevenue', [
            'report' => $reportData,
            'selectedDate' => $date,
            'selectedStaffId' => $staffId,
            'staffMembers' => $staffMembers,
        ]);
    }

    public function occupancy(Request $request, GenerateOccupancyReportAction $action)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::today()->toDateString());

        $reportData = $action->execute($hotel, $startDate, $endDate);

        return Inertia::render('Reports/Occupancy', [
            'report' => $reportData,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    public function expenses(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::today()->toDateString());

        $query = Expense::where('hotel_id', $hotel->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->with('recordedBy')
            ->orderByDesc('date');

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        $expenses = $query->paginate(20)->withQueryString();

        // Summary by category
        $allPeriodExpenses = Expense::where('hotel_id', $hotel->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->get();

        $categorySummary = [];
        foreach (ExpenseCategoryEnum::cases() as $cat) {
            $matched = $allPeriodExpenses->where('category', $cat);
            $catTotal = number_format((float) $matched->sum('amount'), 2, '.', '');
            $categorySummary[$cat->value] = [
                'label' => $cat->label(),
                'count' => $matched->count(),
                'total' => $catTotal,
                'total_kobo' => (int) round(((float) $catTotal) * 100),
            ];
        }

        $totalExpenses = number_format((float) $allPeriodExpenses->sum('amount'), 2, '.', '');

        // Revenue for same period for P&L snapshot
        $totalRevenue = number_format((float) FolioItem::whereHas('folio', fn ($q) => $q->where('hotel_id', $hotel->id))
            ->whereBetween('created_at', [Carbon::parse($startDate)->startOfDay(), Carbon::parse($endDate)->endOfDay()])
            ->where('is_void', false)
            ->sum('amount'), 2, '.', '');

        $operatingProfit = bcsub($totalRevenue, $totalExpenses, 2);

        $categories = collect(ExpenseCategoryEnum::cases())->map(fn ($c) => [
            'value' => $c->value,
            'label' => $c->label(),
        ]);

        return Inertia::render('Reports/Expenses', [
            'expenses' => $expenses,
            'categorySummary' => $categorySummary,
            'categories' => $categories,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'pnl' => [
                'total_revenue' => $totalRevenue,
                'total_expenses' => $totalExpenses,
                'operating_profit' => $operatingProfit,
                'total_revenue_kobo' => (int) round(((float) $totalRevenue) * 100),
                'total_expenses_kobo' => (int) round(((float) $totalExpenses) * 100),
                'operating_profit_kobo' => (int) round(((float) $operatingProfit) * 100),
            ],
            'filters' => $request->only(['category']),
        ]);
    }

    public function storeExpense(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $amount = $request->input('amount') ?? $request->input('amount_naira');
        $request->merge(['amount' => $amount]);

        $validated = $request->validate([
            'category' => 'required|string',
            'title' => 'required|string|max:200',
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'payment_method' => 'required|string|in:cash,bank_transfer,pos,cheque',
            'vendor' => 'nullable|string|max:150',
            'receipt_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $amountFormatted = number_format((float) $validated['amount'], 2, '.', '');

        $expense = Expense::create([
            'hotel_id' => $hotel->id,
            'category' => $validated['category'],
            'title' => $validated['title'],
            'amount' => $amountFormatted,
            'date' => $validated['date'],
            'payment_method' => $validated['payment_method'],
            'recorded_by' => auth()->id(),
            'vendor' => $validated['vendor'] ?? null,
            'receipt_reference' => $validated['receipt_reference'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        if (function_exists('log_new')) {
            log_new("Logged expense: '{$expense->title}' (₦{$amountFormatted}) under {$expense->category->label()}");
        }

        return back()->with('success', "Expense '{$expense->title}' recorded successfully.");
    }

    public function auditLog(Request $request)
    {
        $query = Log::with('user')->orderByDesc('id');

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where('log', 'like', "%{$search}%");
        }

        $logs = $query->paginate(25)->withQueryString();

        return Inertia::render('Reports/AuditLog', [
            'logs' => $logs,
            'filters' => $request->only(['search']),
        ]);
    }

    public function export(Request $request, string $report)
    {
        $user = auth()->user();
        $hotel = $user && $user->current_hotel_id
            ? Hotel::find($user->current_hotel_id)
            : Hotel::first();
        $format = strtolower((string) $request->query('format', 'csv'));

        if (in_array($format, ['pdf', 'excel', 'xls'], true) && $hotel && ! $hotel->hasFeature(HotelFeatureEnum::PdfExcelExports)) {
            $msg = "The 'PDF & Excel Report Exports' feature is currently disabled for this property.";
            return $request->expectsJson()
                ? response()->json(['error' => $msg], 403)
                : back()->with('error', $msg);
        }

        if ($report === 'expenses') {
            $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
            $endDate = $request->query('end_date', Carbon::today()->toDateString());

            $expenses = Expense::where('hotel_id', $hotel->id)
                ->whereBetween('date', [$startDate, $endDate])
                ->with('recordedBy')
                ->orderByDesc('date')
                ->get();

            $headers = ['ID', 'Date', 'Category', 'Title', 'Amount (NGN)', 'Payment Method', 'Vendor', 'Receipt Ref', 'Logged By'];
            $rows = $expenses->map(fn ($exp) => [
                $exp->id,
                $exp->date->toDateString(),
                $exp->category->label(),
                $exp->title,
                number_format((float) $exp->amount, 2, '.', ''),
                $exp->payment_method,
                $exp->vendor ?? '',
                $exp->receipt_reference ?? '',
                $exp->recordedBy?->name ?? 'System',
            ])->all();

            return $this->deliverExport($hotel, $format, "hotel_expenses_{$startDate}_to_{$endDate}", 'Operational Expenses Report', "{$startDate} to {$endDate}", $headers, $rows);
        }

        if ($report === 'occupancy') {
            $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
            $endDate = $request->query('end_date', Carbon::today()->toDateString());
            $action = app(GenerateOccupancyReportAction::class);
            $data = $action->execute($hotel, $startDate, $endDate);

            $headers = ['Metric / Room Type', 'Value'];
            $rows = [
                ['Occupancy Rate (%)', ($data['summary']['occupancy_rate'] ?? 0) . '%'],
                ['Average Daily Rate (ADR)', 'NGN ' . number_format((float) ($data['summary']['adr'] ?? (($data['summary']['adr_kobo'] ?? 0) / 100)), 2)],
                ['RevPAR', 'NGN ' . number_format((float) ($data['summary']['revpar'] ?? (($data['summary']['revpar_kobo'] ?? 0) / 100)), 2)],
                ['Total Room Nights Sold', $data['summary']['sold_room_nights'] ?? 0],
                ['Total Available Room Nights', $data['summary']['available_room_nights'] ?? 0],
            ];

            foreach ($data['by_room_type'] ?? [] as $rt) {
                $rows[] = [
                    "Room Type: {$rt['name']}",
                    "Sold: {$rt['sold_nights']} | Occ: {$rt['occupancy_rate']}% | ADR: NGN " . number_format((float) ($rt['adr'] ?? (($rt['adr_kobo'] ?? 0) / 100)), 2),
                ];
            }

            return $this->deliverExport($hotel, $format, "occupancy_report_{$startDate}_to_{$endDate}", 'Occupancy, ADR & RevPAR Report', "{$startDate} to {$endDate}", $headers, $rows);
        }

        // Daily Revenue
        $date = $request->query('date', Carbon::today()->toDateString());
        $staffId = $request->filled('staff_id') ? (int) $request->query('staff_id') : null;
        $staffMember = $staffId ? User::where('current_hotel_id', $hotel->id)->find($staffId) : null;
        $action = app(GenerateDailyRevenueReportAction::class);
        $data = $action->execute($hotel, $date, $staffMember?->id);

        $headers = ['Category', 'Amount (NGN)'];
        $rows = [
            ['Room Accommodation', number_format((float) ($data['streams']['room_charges'] ?? ($data['streams']['room_charges_kobo'] / 100)), 2)],
            ['Food & Beverage (POS)', number_format((float) ($data['streams']['pos_charges'] ?? ($data['streams']['pos_charges_kobo'] / 100)), 2)],
            ['Taxes (VAT + Consumption)', number_format((float) ($data['streams']['tax'] ?? ($data['streams']['tax_kobo'] / 100)), 2)],
            ['Service Charge (10%)', number_format((float) ($data['streams']['service_charge'] ?? ($data['streams']['service_charge_kobo'] / 100)), 2)],
            ['Laundry', number_format((float) ($data['streams']['laundry'] ?? ($data['streams']['laundry_kobo'] / 100)), 2)],
            ['Total Billed', number_format((float) ($data['summary']['total_billed'] ?? ($data['summary']['total_billed_kobo'] / 100)), 2)],
            ['Total Payments Collected', number_format((float) ($data['summary']['total_collected'] ?? ($data['summary']['total_collected_kobo'] / 100)), 2)],
        ];

        $subtitle = "Date: {$date}" . ($staffMember ? " | Staff: {$staffMember->name}" : ' | All Staff');
        $filename = "daily_revenue_{$date}" . ($staffMember ? "_staff_{$staffMember->id}" : '');

        return $this->deliverExport($hotel, $format, $filename, 'Daily Revenue Audit Report', $subtitle, $headers, $rows);
    }

    private function deliverExport(Hotel $hotel, string $format, string $filename, string $title, string $subtitle, array $headers, array $rows)
    {
        if ($format === 'pdf') {
            $pdf = Pdf::loadView('pdf.report', [
                'hotel' => $hotel,
                'title' => $title,
                'subtitle' => $subtitle,
                'headers' => $headers,
                'rows' => $rows,
            ])->setPaper('a4', 'landscape');

            return $pdf->download("{$filename}.pdf");
        }

        if (in_array($format, ['excel', 'xls'], true)) {
            $html = view('pdf.report', [
                'hotel' => $hotel,
                'title' => $title,
                'subtitle' => $subtitle,
                'headers' => $headers,
                'rows' => $rows,
            ])->render();

            return response($html, 200, [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}.xls\"",
            ]);
        }

        return new StreamedResponse(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
        ]);
    }
}
