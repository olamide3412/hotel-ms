<?php

namespace App\Actions\Reports;

use App\Enums\FolioItemSourceEnum;
use App\Enums\PaymentMethodEnum;
use App\Models\FolioItem;
use App\Models\Hotel;
use App\Models\Payment;
use Carbon\Carbon;

class GenerateDailyRevenueReportAction
{
    public function execute(Hotel $hotel, string $date, ?int $staffId = null): array
    {
        $startOfDay = Carbon::parse($date)->startOfDay();
        $endOfDay = Carbon::parse($date)->endOfDay();

        // 1. Fetch Folio Items for the day (optionally filtered by posting staff)
        $folioItemsQuery = FolioItem::whereHas('folio', fn ($q) => $q->where('hotel_id', $hotel->id))
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->where('is_void', false)
            ->with(['folio.reservation.guest', 'folio.reservation.room', 'postedBy']);

        if ($staffId) {
            $folioItemsQuery->where('posted_by', $staffId);
        }

        $folioItems = $folioItemsQuery->get();

        // Group by revenue streams
        $roomCharges = number_format((float) $folioItems->where('source_type', FolioItemSourceEnum::RoomCharge)->sum('amount'), 2, '.', '');
        $posCharges = number_format((float) $folioItems->where('source_type', FolioItemSourceEnum::Pos)->sum('amount'), 2, '.', '');
        $tax = number_format((float) $folioItems->where('source_type', FolioItemSourceEnum::Tax)->sum('amount'), 2, '.', '');
        $serviceCharge = number_format((float) $folioItems->where('source_type', FolioItemSourceEnum::ServiceCharge)->sum('amount'), 2, '.', '');
        $laundry = number_format((float) $folioItems->where('source_type', FolioItemSourceEnum::Laundry)->sum('amount'), 2, '.', '');
        $misc = number_format((float) $folioItems->where('source_type', FolioItemSourceEnum::Misc)->sum('amount'), 2, '.', '');
        $discount = number_format((float) $folioItems->where('source_type', FolioItemSourceEnum::Discount)->sum('amount'), 2, '.', '');

        $totalRevenueBilled = bcsub(
            bcadd(bcadd(bcadd(bcadd(bcadd($roomCharges, $posCharges, 2), $tax, 2), $serviceCharge, 2), $laundry, 2), $misc, 2),
            $discount,
            2
        );
        $totalRevenueBilled = number_format((float) $totalRevenueBilled, 2, '.', '');

        // 2. Fetch Payments for the day (optionally filtered by receiving staff/cashier)
        $paymentsQuery = Payment::where('hotel_id', $hotel->id)
            ->where(function ($q) use ($startOfDay, $endOfDay) {
                $q->whereBetween('received_at', [$startOfDay, $endOfDay])
                  ->orWhere(function ($sub) use ($startOfDay, $endOfDay) {
                      $sub->whereNull('received_at')->whereBetween('created_at', [$startOfDay, $endOfDay]);
                  });
            })
            ->with(['folio.reservation.guest', 'receivedBy']);

        if ($staffId) {
            $paymentsQuery->where('received_by', $staffId);
        }

        $payments = $paymentsQuery->get();

        // Group collections by staff member for admin accountability
        $paymentsByStaff = $payments
            ->groupBy(fn ($p) => $p->received_by ?: 0)
            ->map(function ($group, $uid) {
                $first = $group->first();
                $total = number_format((float) $group->sum('amount'), 2, '.', '');

                return [
                    'staff_id' => $uid ? (int) $uid : null,
                    'name' => $first->receivedBy?->name ?: 'Online / System',
                    'count' => $group->count(),
                    'total' => $total,
                ];
            })
            ->sortByDesc(fn ($row) => (float) $row['total'])
            ->values()
            ->all();

        $paymentsByMethod = [];
        foreach (PaymentMethodEnum::cases() as $method) {
            $matched = $payments->where('method', $method);
            $methodTotal = number_format((float) $matched->sum('amount'), 2, '.', '');
            $paymentsByMethod[$method->value] = [
                'label' => $method->label(),
                'count' => $matched->count(),
                'total' => $methodTotal,
                'total_kobo' => (int) round(((float) $methodTotal) * 100),
            ];
        }

        $totalPaymentsCollected = number_format((float) $payments->sum('amount'), 2, '.', '');
        $variance = bcsub($totalPaymentsCollected, $totalRevenueBilled, 2);

        return [
            'date' => $date,
            'summary' => [
                'total_billed' => $totalRevenueBilled,
                'total_collected' => $totalPaymentsCollected,
                'variance' => $variance,
                'total_billed_kobo' => (int) round(((float) $totalRevenueBilled) * 100),
                'total_collected_kobo' => (int) round(((float) $totalPaymentsCollected) * 100),
                'variance_kobo' => (int) round(((float) $variance) * 100),
            ],
            'streams' => [
                'room_charges' => $roomCharges,
                'pos_charges' => $posCharges,
                'tax' => $tax,
                'service_charge' => $serviceCharge,
                'laundry' => $laundry,
                'misc' => $misc,
                'discount' => $discount,
                'room_charges_kobo' => (int) round(((float) $roomCharges) * 100),
                'pos_charges_kobo' => (int) round(((float) $posCharges) * 100),
                'tax_kobo' => (int) round(((float) $tax) * 100),
                'service_charge_kobo' => (int) round(((float) $serviceCharge) * 100),
                'laundry_kobo' => (int) round(((float) $laundry) * 100),
                'misc_kobo' => (int) round(((float) $misc) * 100),
                'discount_kobo' => (int) round(((float) $discount) * 100),
            ],
            'payments_by_method' => $paymentsByMethod,
            'payments_by_staff' => $paymentsByStaff,
            'recent_transactions' => $folioItems->take(20)->values(),
            'recent_payments' => $payments->take(20)->values(),
        ];
    }
}
