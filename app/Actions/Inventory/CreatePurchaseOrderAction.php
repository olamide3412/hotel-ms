<?php

namespace App\Actions\Inventory;

use App\Enums\PurchaseOrderStatusEnum;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreatePurchaseOrderAction
{
    public function execute(
        Supplier $supplier,
        array $items,
        ?string $notes = null,
        ?int $orderedBy = null,
        bool $markOrdered = true
    ): PurchaseOrder {
        return DB::transaction(function () use ($supplier, $items, $notes, $orderedBy, $markOrdered) {
            $userId = $orderedBy ?? auth()->id();
            $datePrefix = Carbon::now()->format('Ymd');
            $randomSuffix = strtoupper(Str::random(4));
            $poNumber = "PO-{$datePrefix}-{$randomSuffix}";

            $total = '0.00';
            $itemsData = [];

            foreach ($items as $item) {
                $qty = (float) $item['quantity'];
                $unitCost = $item['unit_cost'] ?? null;
                if ($unitCost === null && isset($item['unit_cost_kobo'])) {
                    $unitCost = bcdiv((string) $item['unit_cost_kobo'], '100', 2);
                }
                $unitCost = number_format((float) ($unitCost ?? 0), 2, '.', '');
                $subtotal = bcmul($unitCost, (string) $qty, 2);
                $total = bcadd($total, $subtotal, 2);

                $itemsData[] = [
                    'stock_item_id' => $item['stock_item_id'],
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $subtotal,
                ];
            }

            $status = $markOrdered ? PurchaseOrderStatusEnum::Ordered : PurchaseOrderStatusEnum::Draft;

            $po = PurchaseOrder::create([
                'hotel_id' => $supplier->hotel_id,
                'supplier_id' => $supplier->id,
                'po_number' => $poNumber,
                'status' => $status->value,
                'ordered_by' => $userId,
                'ordered_at' => $markOrdered ? Carbon::now() : null,
                'total' => $total,
                'notes' => $notes,
            ]);

            foreach ($itemsData as $data) {
                $po->items()->create($data);
            }

            if (function_exists('log_new')) {
                log_new("Created Purchase Order #{$po->po_number} for supplier {$supplier->name}. Total: ₦{$total}");
            }

            return $po->fresh(['supplier', 'items.stockItem', 'orderedBy']);
        });
    }
}
