<?php

namespace App\Actions\Inventory;

use App\Enums\PurchaseOrderStatusEnum;
use App\Enums\StockAdjustmentTypeEnum;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivePurchaseOrderAction
{
    public function execute(PurchaseOrder $po, ?int $receivedBy = null): PurchaseOrder
    {
        if ($po->status === PurchaseOrderStatusEnum::Received) {
            throw ValidationException::withMessages(['po' => 'Purchase Order has already been received.']);
        }

        if ($po->status === PurchaseOrderStatusEnum::Cancelled) {
            throw ValidationException::withMessages(['po' => 'Cannot receive a cancelled Purchase Order.']);
        }

        return DB::transaction(function () use ($po, $receivedBy) {
            $userId = $receivedBy ?? auth()->id();

            $po->update([
                'status' => PurchaseOrderStatusEnum::Received->value,
                'received_at' => Carbon::now(),
                'received_by' => $userId,
            ]);

            foreach ($po->items as $orderItem) {
                $stockItem = $orderItem->stockItem;
                if (!$stockItem) continue;

                $qtyReceived = (float) $orderItem->quantity;
                $oldQty = (float) $stockItem->current_quantity;
                $newQty = $oldQty + $qtyReceived;

                $unitCost = (float) ($orderItem->unit_cost ?? 0) > 0 ? $orderItem->unit_cost : $stockItem->cost_per_unit;

                $stockItem->update([
                    'current_quantity' => $newQty,
                    'cost_per_unit' => $unitCost,
                ]);

                StockAdjustment::create([
                    'hotel_id' => $po->hotel_id,
                    'stock_item_id' => $stockItem->id,
                    'type' => StockAdjustmentTypeEnum::In->value,
                    'quantity' => $qtyReceived,
                    'reason' => "Received from PO #{$po->po_number} ({$po->supplier?->name})",
                    'adjusted_by' => $userId,
                ]);
            }

            if (function_exists('log_new')) {
                log_new("Purchase Order #{$po->po_number} received & inventory restocked.");
            }

            return $po->fresh(['supplier', 'items.stockItem', 'orderedBy', 'receivedBy']);
        });
    }
}
