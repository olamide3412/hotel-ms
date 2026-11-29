<?php

namespace App\Actions\Billing;

use App\Models\Folio;
use App\Models\FolioItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoidFolioItemAction
{
    public function execute(Folio $folio, FolioItem $item, string $reason, ?int $voidedBy = null): FolioItem
    {
        if ($item->folio_id !== $folio->id) {
            throw ValidationException::withMessages([
                'item' => 'This item does not belong to the specified folio.',
            ]);
        }

        if ($item->is_void) {
            throw ValidationException::withMessages([
                'item' => 'This item has already been voided.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A valid reason must be provided to void a charge.',
            ]);
        }

        return DB::transaction(function () use ($folio, $item, $reason, $voidedBy) {
            $now = Carbon::now();
            $userId = $voidedBy ?? auth()->id();

            $item->update([
                'is_void' => true,
                'voided_by' => $userId,
                'void_reason' => $reason,
                'voided_at' => $now,
            ]);

            // Also void any associated taxes or service charge items linked to this base item
            FolioItem::where('folio_id', $folio->id)
                ->where('source_reference_type', FolioItem::class)
                ->where('source_reference_id', $item->id)
                ->where('is_void', false)
                ->update([
                    'is_void' => true,
                    'voided_by' => $userId,
                    'void_reason' => "Voided automatically due to parent item void: {$reason}",
                    'voided_at' => $now,
                ]);

            log_new("Voided Folio Item #{$item->id} ({$item->description}) on Folio #{$folio->folio_number}. Reason: {$reason}");

            return $item->fresh();
        });
    }
}
