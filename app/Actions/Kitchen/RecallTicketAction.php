<?php

namespace App\Actions\Kitchen;

use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosOrderStatusEnum;
use App\Models\Hotel;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecallTicketAction
{
    public function execute(?int $orderId = null, ?Hotel $hotel = null): PosOrder
    {
        $hotel = $hotel ?: auth()->user()?->currentHotel ?: Hotel::first();

        return DB::transaction(function () use ($orderId, $hotel) {
            $query = PosOrder::where('hotel_id', $hotel->id)
                ->whereIn('status', [PosOrderStatusEnum::Ready->value, PosOrderStatusEnum::Served->value]);

            $order = $orderId ? $query->findOrFail($orderId) : $query->latest('updated_at')->first();

            if (!$order) {
                throw ValidationException::withMessages([
                    'order' => 'No recently bumped or served tickets available to recall.',
                ]);
            }

            $order->update(['status' => PosOrderStatusEnum::SentToKitchen->value]);

            PosOrderItem::where('pos_order_id', $order->id)
                ->where('status', '!=', PosOrderItemStatusEnum::Voided->value)
                ->update(['status' => PosOrderItemStatusEnum::Acknowledged->value]);

            log_new("KDS Recalled Order #{$order->order_number} back to active queue.");

            return $order->fresh(['items.menuItem', 'table', 'reservation']);
        });
    }
}
