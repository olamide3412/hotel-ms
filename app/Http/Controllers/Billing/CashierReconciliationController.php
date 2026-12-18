<?php

namespace App\Http\Controllers\Billing;

use App\Enums\PaymentMethodEnum;
use App\Enums\PosSettlementMethodEnum;
use App\Enums\RoleEnums;
use App\Http\Controllers\Controller;
use App\Models\CashierReconciliation;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\PosSettlement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CashierReconciliationController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $hotel = $user?->currentHotel ?: Hotel::first();
        $date = $request->query('date', Carbon::today('Africa/Lagos')->toDateString());
        $canFilterStaff = $this->canManageAllCashiers($user);

        $staffList = $canFilterStaff
            ? User::where('current_hotel_id', $hotel->id)
                ->orderBy('name')
                ->get(['id', 'name', 'role'])
            : collect();

        // Staff default to their own shift; managers/admins/accountants can inspect any branch cashier or 'all'
        $requestedCashier = $request->query('cashier_id');
        if ($canFilterStaff) {
            $selectedCashierId = ($requestedCashier === null || $requestedCashier === '' || $requestedCashier === 'all')
                ? null
                : (int) $requestedCashier;

            if ($selectedCashierId !== null && ! $staffList->contains('id', $selectedCashierId)) {
                $selectedCashierId = null;
            }
        } else {
            $selectedCashierId = $user?->id ? (int) $user->id : null;
        }

        $expected = $this->calculateExpectedTotals($hotel->id, $date, $selectedCashierId);

        $historyQuery = CashierReconciliation::where('hotel_id', $hotel->id)
            ->with('cashier:id,name,role')
            ->orderByDesc('shift_date')
            ->orderByDesc('id');

        if ($selectedCashierId !== null) {
            $historyQuery->where('cashier_id', $selectedCashierId);
        }

        $history = $historyQuery->paginate(15)->withQueryString();

        return Inertia::render('Billing/CashierReconciliation', [
            'selectedDate' => $date,
            'selectedCashierId' => $selectedCashierId,
            'canFilterStaff' => $canFilterStaff,
            'staffList' => $staffList,
            'currentUserName' => $user?->name ?? 'Staff',
            'expected' => $expected,
            'history' => $history,
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $hotel = $user?->currentHotel ?: Hotel::first();
        $canFilterStaff = $this->canManageAllCashiers($user);

        $validated = $request->validate([
            'shift_date' => ['required', 'date'],
            'cashier_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('users', 'id')->where('current_hotel_id', $hotel->id)],
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'actual_pos_card' => ['required', 'numeric', 'min:0'],
            'actual_transfer' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $targetCashierId = ($canFilterStaff && !empty($validated['cashier_id']))
            ? (int) $validated['cashier_id']
            : (int) $user->id;

        $expected = $this->calculateExpectedTotals($hotel->id, $validated['shift_date'], $targetCashierId);

        $expectedTotal = (float) $expected['cash'] + (float) $expected['pos_card'] + (float) $expected['transfer'];
        $actualTotal = (float) $validated['actual_cash'] + (float) $validated['actual_pos_card'] + (float) $validated['actual_transfer'];
        $variance = round($actualTotal - $expectedTotal, 2);

        $rec = CashierReconciliation::create([
            'hotel_id' => $hotel->id,
            'cashier_id' => $targetCashierId,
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

        $cashierName = $targetCashierId === (int) $user->id
            ? $user->name
            : (User::find($targetCashierId)?->name ?? "User #{$targetCashierId}");

        if (function_exists('log_new')) {
            log_new("Cashier shift reconciliation logged for {$cashierName} on {$validated['shift_date']} (Variance: ₦" . number_format($variance, 2) . ")");
        }

        return back()->with('success', "Shift reconciliation recorded for {$cashierName} on {$validated['shift_date']}.");
    }

    private function canManageAllCashiers(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->isSuperAdmin() || in_array(strtolower((string) $user->role), [
            strtolower(RoleEnums::HotelManager->value),
            strtolower(RoleEnums::Administrator->value),
            strtolower(RoleEnums::Accountant->value),
        ], true);
    }

    private function calculateExpectedTotals(int $hotelId, string $date, ?int $cashierId = null): array
    {
        $start = Carbon::parse($date)->startOfDay();
        $end = Carbon::parse($date)->endOfDay();

        $folioPaymentsQuery = Payment::where('hotel_id', $hotelId)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('received_at', [$start, $end])
                    ->orWhere(function ($sub) use ($start, $end) {
                        $sub->whereNull('received_at')->whereBetween('created_at', [$start, $end]);
                    });
            });

        $posSettlementsQuery = PosSettlement::whereHas('order', fn($q) => $q->where('hotel_id', $hotelId))
            ->whereBetween('created_at', [$start, $end]);

        if ($cashierId !== null) {
            $folioPaymentsQuery->where('received_by', $cashierId);
            $posSettlementsQuery->where('cashier_id', $cashierId);
        }

        $folioPayments = $folioPaymentsQuery->get();
        $posSettlements = $posSettlementsQuery->get();

        $cash = (float) $folioPayments->where('method', PaymentMethodEnum::Cash)->sum('amount')
            + (float) $posSettlements->where('method', PosSettlementMethodEnum::Cash)->sum('amount');

        $posCard = (float) $folioPayments->where('method', PaymentMethodEnum::CardTerminal)->sum('amount')
            + (float) $posSettlements->where('method', PosSettlementMethodEnum::CardTerminal)->sum('amount');

        $transfer = (float) $folioPayments->where('method', PaymentMethodEnum::BankTransfer)->sum('amount')
            + (float) $posSettlements->where('method', PosSettlementMethodEnum::BankTransfer)->sum('amount');

        return [
            'cash' => number_format($cash, 2, '.', ''),
            'pos_card' => number_format($posCard, 2, '.', ''),
            'transfer' => number_format($transfer, 2, '.', ''),
            'total' => number_format($cash + $posCard + $transfer, 2, '.', ''),
        ];
    }
}

