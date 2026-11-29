<?php

namespace App\Actions\Billing;

use App\Enums\FolioItemSourceEnum;
use App\Models\Folio;
use App\Models\Invoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GenerateInvoiceAction
{
    public function execute(Folio $folio, ?string $notes = null): Invoice
    {
        return DB::transaction(function () use ($folio, $notes) {
            $hotel = $folio->hotel;
            $prefix = $hotel ? ($hotel->invoice_prefix ?: 'INV-') : 'INV-';
            $month = Carbon::now()->format('Ym');

            $count = Invoice::where('hotel_id', $folio->hotel_id)
                ->whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->count() + 1;

            $invoiceNumber = sprintf("%s%s-%04d", $prefix, $month, $count);

            $activeItems = $folio->activeItems()->get();

            $subtotal = '0.00';
            $vat = '0.00';
            $serviceCharge = '0.00';
            $consumptionTax = '0.00';

            foreach ($activeItems as $item) {
                $itemAmt = (string) $item->amount;
                if ($item->source_type === FolioItemSourceEnum::Tax) {
                    if (str_contains(strtolower($item->description), 'vat')) {
                        $vat = bcadd($vat, $itemAmt, 2);
                    } else {
                        $consumptionTax = bcadd($consumptionTax, $itemAmt, 2);
                    }
                } elseif ($item->source_type === FolioItemSourceEnum::ServiceCharge) {
                    $serviceCharge = bcadd($serviceCharge, $itemAmt, 2);
                } else {
                    $subtotal = bcadd($subtotal, $itemAmt, 2);
                }
            }

            $total = $folio->totalCharges();
            $totalPaid = $folio->totalPayments();
            $balance = bcsub($total, $totalPaid, 2);

            $invoice = Invoice::create([
                'hotel_id' => $folio->hotel_id,
                'folio_id' => $folio->id,
                'invoice_number' => $invoiceNumber,
                'status' => (float) $balance <= 0 ? 'paid' : 'unpaid',
                'subtotal' => $subtotal,
                'vat' => $vat,
                'service_charge' => $serviceCharge,
                'consumption_tax' => $consumptionTax,
                'total' => $total,
                'total_paid' => $totalPaid,
                'balance' => $balance,
                'notes' => $notes,
                'issued_at' => Carbon::now(),
                'issued_by' => auth()->id(),
            ]);

            log_new("Generated Invoice #{$invoiceNumber} for Folio #{$folio->folio_number}. Total: ₦" . number_format((float) $total, 2));

            return $invoice;
        });
    }
}
