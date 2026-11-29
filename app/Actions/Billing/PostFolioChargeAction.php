<?php

namespace App\Actions\Billing;

use App\Enums\FolioItemSourceEnum;
use App\Models\Folio;
use App\Models\FolioItem;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class PostFolioChargeAction
{
    public function execute(Folio $folio, array $data, bool $applyTaxes = false): FolioItem
    {
        return DB::transaction(function () use ($folio, $data, $applyTaxes) {
            $quantity = (int) ($data['quantity'] ?? 1);
            $unitPrice = $data['unit_price'] ?? null;
            if ($unitPrice === null && isset($data['unit_price_kobo'])) {
                $unitPrice = bcdiv((string) $data['unit_price_kobo'], '100', 2);
            }
            $unitPrice = number_format((float) ($unitPrice ?? 0), 2, '.', '');
            $amount = $data['amount'] ?? bcmul($unitPrice, (string) $quantity, 2);
            $amount = number_format((float) $amount, 2, '.', '');

            $sourceType = $data['source_type'] instanceof FolioItemSourceEnum
                ? $data['source_type']->value
                : ($data['source_type'] ?? FolioItemSourceEnum::Misc->value);

            $postedBy = $data['posted_by'] ?? auth()->id();

            $baseItem = FolioItem::create([
                'folio_id' => $folio->id,
                'source_type' => $sourceType,
                'source_reference_type' => $data['source_reference_type'] ?? null,
                'source_reference_id' => $data['source_reference_id'] ?? null,
                'description' => $data['description'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'amount' => $amount,
                'posted_by' => $postedBy,
            ]);

            if ($applyTaxes && (float) $amount > 0) {
                $hotel = $folio->hotel;

                // 1. Service Charge (default 10% / 1000 bps)
                if ($hotel && $hotel->service_charge_rate_bps > 0) {
                    $scAmount = Money::basisPointsOf($amount, $hotel->service_charge_rate_bps);
                    if ((float) $scAmount > 0) {
                        $ratePercent = $hotel->service_charge_rate_bps / 100;
                        FolioItem::create([
                            'folio_id' => $folio->id,
                            'source_type' => FolioItemSourceEnum::ServiceCharge->value,
                            'source_reference_type' => FolioItem::class,
                            'source_reference_id' => $baseItem->id,
                            'description' => "Service Charge ({$ratePercent}%) - {$data['description']}",
                            'quantity' => 1,
                            'unit_price' => $scAmount,
                            'amount' => $scAmount,
                            'posted_by' => $postedBy,
                        ]);
                    }
                }

                // 2. VAT (default 7.5% / 750 bps)
                if ($hotel && $hotel->vat_rate_bps > 0) {
                    $vatAmount = Money::basisPointsOf($amount, $hotel->vat_rate_bps);
                    if ((float) $vatAmount > 0) {
                        $ratePercent = $hotel->vat_rate_bps / 100;
                        FolioItem::create([
                            'folio_id' => $folio->id,
                            'source_type' => FolioItemSourceEnum::Tax->value,
                            'source_reference_type' => FolioItem::class,
                            'source_reference_id' => $baseItem->id,
                            'description' => "VAT ({$ratePercent}%) - {$data['description']}",
                            'quantity' => 1,
                            'unit_price' => $vatAmount,
                            'amount' => $vatAmount,
                            'posted_by' => $postedBy,
                        ]);
                    }
                }

                // 3. State Consumption Tax (e.g. Lagos 5% / 500 bps)
                if ($hotel && $hotel->consumption_tax_rate_bps > 0) {
                    $consumptionAmount = Money::basisPointsOf($amount, $hotel->consumption_tax_rate_bps);
                    if ((float) $consumptionAmount > 0) {
                        $ratePercent = $hotel->consumption_tax_rate_bps / 100;
                        FolioItem::create([
                            'folio_id' => $folio->id,
                            'source_type' => FolioItemSourceEnum::Tax->value,
                            'source_reference_type' => FolioItem::class,
                            'source_reference_id' => $baseItem->id,
                            'description' => "Consumption Tax ({$ratePercent}%) - {$data['description']}",
                            'quantity' => 1,
                            'unit_price' => $consumptionAmount,
                            'amount' => $consumptionAmount,
                            'posted_by' => $postedBy,
                        ]);
                    }
                }
            }

            return $baseItem;
        });
    }
}
