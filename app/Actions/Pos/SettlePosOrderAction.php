<?php

namespace App\Actions\Pos;

use App\Actions\Billing\PostFolioChargeAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\PosOrderStatusEnum;
use App\Enums\PosSettlementMethodEnum;
use App\Enums\PosTableStatusEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\Folio;
use App\Models\PosOrder;
use App\Models\PosSettlement;
use App\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettlePosOrderAction
{
    public function execute(PosOrder $order, array $settlementsData): PosOrder
    {
        if ($order->activeItems()->count() === 0) {
            throw ValidationException::withMessages([
                'order' => 'Cannot settle an empty order without active items.',
            ]);
        }

        return DB::transaction(function () use ($order, $settlementsData) {
            $cashierId = auth()->id() ?: $order->opened_by;

            foreach ($settlementsData as $settlement) {
                $method = $settlement['method'] instanceof PosSettlementMethodEnum
                    ? $settlement['method']->value
                    : ($settlement['method'] ?? PosSettlementMethodEnum::Cash->value);

                $amount = $settlement['amount'] ?? null;
                if ($amount === null && isset($settlement['amount_kobo'])) {
                    $amount = bcdiv((string) $settlement['amount_kobo'], '100', 2);
                }
                $amount = number_format((float) ($amount ?? 0), 2, '.', '');
                if ((float) $amount <= 0) {
                    continue;
                }

                $folioItemId = null;

                // Handle Bill to Room (Folio Integration)
                if ($method === PosSettlementMethodEnum::RoomCharge->value) {
                    $reservationId = $settlement['reservation_id'] ?? $order->reservation_id;

                    if (!$reservationId) {
                        throw ValidationException::withMessages([
                            'room' => 'A valid checked-in room or reservation must be selected for room charge.',
                        ]);
                    }

                    $reservation = Reservation::where('hotel_id', $order->hotel_id)
                        ->where('id', $reservationId)
                        ->where('status', ReservationStatusEnum::CheckedIn->value)
                        ->first();

                    if (!$reservation) {
                        throw ValidationException::withMessages([
                            'room' => 'The selected room is not currently checked-in.',
                        ]);
                    }

                    // Obtain or open reservation folio
                    $folio = $reservation->folio;
                    if (!$folio) {
                        $month = Carbon::now()->format('Ym');
                        $folioCount = Folio::where('hotel_id', $order->hotel_id)
                            ->whereYear('created_at', Carbon::now()->year)
                            ->whereMonth('created_at', Carbon::now()->month)
                            ->count() + 1;

                        $folio = Folio::create([
                            'hotel_id' => $order->hotel_id,
                            'reservation_id' => $reservation->id,
                            'guest_id' => $reservation->guest_id,
                            'folio_number' => sprintf("FOL-%s-%04d", $month, $folioCount),
                            'status' => \App\Enums\FolioStatusEnum::Open->value,
                            'opened_at' => Carbon::now(),
                            'notes' => "Opened for Room Charge from POS #{$order->order_number}",
                        ]);
                    }

                    // Post charge to Folio with Nigerian taxes
                    $postChargeAction = new PostFolioChargeAction();
                    $postedFolioItem = $postChargeAction->execute($folio, [
                        'description' => "F&B Room Charge - {$order->outlet->name} (Order #{$order->order_number})",
                        'source_type' => FolioItemSourceEnum::Pos,
                        'source_reference_type' => PosOrder::class,
                        'source_reference_id' => $order->id,
                        'quantity' => 1,
                        'unit_price' => $amount,
                        'posted_by' => $cashierId,
                    ], applyTaxes: true);

                    $folioItemId = $postedFolioItem->id;
                    $order->update(['reservation_id' => $reservation->id]);
                }

                PosSettlement::create([
                    'pos_order_id' => $order->id,
                    'method' => $method,
                    'amount' => $amount,
                    'folio_item_id' => $folioItemId,
                    'reference' => $settlement['reference'] ?? null,
                    'bank_name' => $settlement['bank_name'] ?? null,
                    'cashier_id' => $cashierId,
                ]);
            }

            // Check if settled
            if ((float) $order->balance() == 0) {
                $order->update([
                    'status' => PosOrderStatusEnum::Settled->value,
                    'settled_at' => Carbon::now(),
                ]);

                // Free up table
                if ($order->table) {
                    $order->table->update(['status' => PosTableStatusEnum::Free->value]);
                }

                log_new("POS Order #{$order->order_number} fully settled.");
            }

            return $order->fresh(['settlements', 'items', 'table', 'reservation']);
        });
    }
}
