<?php

namespace App\Actions\Billing;

use App\Enums\FolioItemSourceEnum;
use App\Models\Folio;
use App\Models\FolioItem;
use Illuminate\Validation\ValidationException;

class ApplyFolioDiscountAction
{
    public function execute(Folio $folio, string $amount, string $reason, ?int $actorId = null): FolioItem
    {
        $amountFormatted = number_format((float) $amount, 2, '.', '');
        if ((float) $amountFormatted <= 0) {
            throw ValidationException::withMessages(['amount' => 'Discount amount must be greater than zero.']);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A mandatory reason is required for folio discounts.']);
        }

        $item = FolioItem::create([
            'folio_id' => $folio->id,
            'description' => "Discount: {$reason}",
            'source_type' => FolioItemSourceEnum::Discount->value,
            'quantity' => 1,
            'unit_price' => '-' . $amountFormatted,
            'amount' => '-' . $amountFormatted,
            'posted_by' => $actorId ?: auth()->id(),
        ]);

        if (function_exists('log_new')) {
            log_new("Applied ₦{$amountFormatted} discount to Folio #{$folio->folio_number}. Reason: {$reason}");
        }

        return $item;
    }
}

