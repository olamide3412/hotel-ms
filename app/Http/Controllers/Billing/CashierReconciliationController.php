<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\CashierReconciliation;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\PosSettlement;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CashierReconciliationController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $date = $request->query('date', Carbon::today()->toDateString());

        $expected = $this->calculateExpectedTotals($hotel->id, $date);

        $history = CashierReconciliation::where('hotel_id', $hotel->id)
            ->with('cashier:id,name,role')
            ->orderByDesc('shift_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Billing/CashierReconciliation', [
            'selectedDate' => $date,
            'expected' => $expected,
            'history' => $history,
        ]);
    }

    public function store(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'shift_date' => ['required', 'date'],
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'actual_pos_card' => ['required', 'numeric', 'min:0'],
            'actual_transfer' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $expected = $this->calculateExpectedTotals($hotel->id, $validated['shift_date']);

        $expectedTotal = (float) $expected['cash'] + (float) $expected['pos_card'] + (float) $expected['transfer'];
        $actualTotal = (float) $validated['actual_cash'] + (float) $validated['actual_pos_card'] + (float) $validated['actual_transfer'];
        $variance = round($actualTotal - $expectedTotal, 2);

        $rec = CashierReconciliation::create([
            'hotel_id' => $hotel->id,
            'cashier_id' => auth()->id(),
            'shift_date' => $validated['shift_date'],
            'expected_cash' => number_format((float) $expected['cash'], 2, '.', ''),
            'actual_cash' => number_format((float) $validated['actual_cash'], 2, '.', ''),
            'expected_pos_card' => number_format((float) $expected['pos_card'], 2, '.', ''),
            'actual_pos_card' => number_format((float) $validated['actual_pos_card'], 2, '.', ''),
            'expected_transfer' => number_format((float) $expected['transfer'], 2, '.', ''),
            'actual_transfer' => number_format((float) $validated['actual_transfer'], 2, '.', ''),
            'variance' => number_format($variance, 2, '.', ''),
            'notes' => $validated['notes'] ?? null,
            'reconciled_at' => Carbon::now(),
        ]);

        if (function_exists('log_new')) {
            log_new("Cashier shift reconciliation logged for {$validated['shift_date']} (Variance: ₦" . number_format($variance, 2) . ")");
        }

        return back()->with('success', "Shift reconciliation recorded for {$validated['shift_date']}.");
    }

    private function calculateExpectedTotals(int $hotelId, string $date): array
    {
        $start = Carbon::parse($date)->startOfDay();
        $end = Carbon::parse($date)->endOfDay();

        $folioPayments = Payment::where('hotel_id', $hotelId)
            ->whereBetween('received_at', [$start, $end])
            ->get();

        $posSettlements = PosSettlement::whereHas('order', fn ($q) => $q->where('hotel_id', $hotelId))
            ->whereBetween('created_at', [$start, $end])
            ->get();

        $cash = (float) $folioPayments->where('method', 'cash')->sum('amount')
            + (float) $posSettlements->where('method', 'cash')->sum('amount');

        $posCard = (float) $folioPayments->whereIn('method', ['card_terminal', 'pos'])->sum('amount')
            + (float) $posSettlements->whereIn('method', ['card_terminal', 'pos'])->sum('amount');

        $transfer = (float) $folioPayments->where('method', 'bank_transfer')->sum('amount')
            + (float) $posSettlements->where('method', 'bank_transfer')->sum('amount');

        return [
            'cash' => number_format($cash, 2, '.', ''),
            'pos_card' => number_format($posCard, 2, '.', ''),
            'transfer' => number_format($transfer, 2, '.', ''),
            'total' => number_format($cash + $posCard + $transfer, 2, '.', ''),
        ];
    }
}

