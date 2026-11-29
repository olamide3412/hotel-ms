<?php

namespace App\Actions\Pos;

use App\Enums\PosOrderItemStatusEnum;
use App\Models\MenuItem;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddPosOrderItemAction
{
    public function execute(PosOrder $order, MenuItem $menuItem, int $quantity = 1, ?string $notes = null): PosOrderItem
    {
        if (!$menuItem->is_available) {
            throw ValidationException::withMessages([
                'menu_item' => "{$menuItem->name} is currently 86'd (unavailable).",
            ]);
        }

        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity must be at least 1.',
            ]);
        }

        return DB::transaction(function () use ($order, $menuItem, $quantity, $notes) {
            // Check if existing item in 'new' state with matching notes
            $existing = PosOrderItem::where('pos_order_id', $order->id)
                ->where('menu_item_id', $menuItem->id)
                ->where('status', PosOrderItemStatusEnum::New->value)
                ->where('notes', $notes)
                ->first();

            if ($existing) {
                $newQty = $existing->quantity + $quantity;
                $existing->update([
                    'quantity' => $newQty,
                    'total_price' => bcmul((string) $existing->unit_price, (string) $newQty, 2),
                ]);
                return $existing->fresh();
            }

            $unitPrice = (string) $menuItem->price;
            return PosOrderItem::create([
                'pos_order_id' => $order->id,
                'menu_item_id' => $menuItem->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_price' => bcmul($unitPrice, (string) $quantity, 2),
                'notes' => $notes,
                'status' => PosOrderItemStatusEnum::New->value,
            ]);
        });
    }
}
