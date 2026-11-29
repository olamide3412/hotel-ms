<?php

namespace App\Http\Controllers\Billing;

use App\Actions\Billing\ApplyFolioDiscountAction;
use App\Actions\Billing\GenerateInvoiceAction;
use App\Actions\Billing\PostFolioChargeAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\RecordRefundAction;
use App\Actions\Billing\VoidFolioItemAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\FolioStatusEnum;
use App\Enums\PaymentMethodEnum;
use App\Enums\RoleEnums;
use App\Http\Controllers\Controller;
use App\Models\Folio;
use App\Models\FolioItem;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FolioController extends Controller
{
    public function show(Folio $folio)
    {
        $folio->load([
            'hotel',
            'reservation.room',
            'reservation.roomType',
            'guest',
            'items' => function ($query) {
                $query->with(['postedBy', 'voidedBy'])->orderBy('created_at', 'asc');
            },
            'payments.receivedBy',
            'invoices.issuedBy',
        ]);

        $hotel = $folio->hotel;
        $paymentMethods = collect(PaymentMethodEnum::cases())
            ->filter(function (PaymentMethodEnum $case) use ($hotel) {
                if ($case === PaymentMethodEnum::Paystack && $hotel && ! $hotel->hasFeature(\App\Enums\HotelFeatureEnum::Paystack)) {
                    return false;
                }
                if ($case === PaymentMethodEnum::Flutterwave && $hotel && ! $hotel->hasFeature(\App\Enums\HotelFeatureEnum::Flutterwave)) {
                    return false;
                }
                return true;
            })
            ->map(fn ($case) => [
                'value' => $case->value,
                'label' => $case->label(),
            ])
            ->values();

        $chargeSources = collect(FolioItemSourceEnum::cases())
            ->filter(fn ($case) => !in_array($case, [FolioItemSourceEnum::Tax, FolioItemSourceEnum::ServiceCharge]))
            ->map(fn ($case) => [
                'value' => $case->value,
                'label' => $case->label(),
            ])
            ->values();

        return Inertia::render('Billing/FolioShow', [
            'folio' => $folio,
            'metrics' => [
                'total_charges' => $folio->totalCharges(),
                'total_payments' => $folio->totalPayments(),
                'balance' => $folio->balance(),
                'total_charges_kobo' => $folio->totalChargesKobo(),
                'total_payments_kobo' => $folio->totalPaymentsKobo(),
                'balance_kobo' => $folio->balanceKobo(),
                'is_settled' => $folio->isSettled(),
            ],
            'paymentMethods' => $paymentMethods,
            'chargeSources' => $chargeSources,
        ]);
    }

    public function addCharge(Request $request, Folio $folio, PostFolioChargeAction $action)
    {
        $validated = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'source_type' => ['required', 'string'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'apply_taxes' => ['boolean'],
        ]);

        $action->execute($folio, [
            'description' => $validated['description'],
            'source_type' => $validated['source_type'],
            'quantity' => (int) $validated['quantity'],
            'unit_price' => number_format((float) $validated['unit_price'], 2, '.', ''),
            'posted_by' => auth()->id(),
        ], applyTaxes: $request->boolean('apply_taxes', false));

        return back()->with('success', 'Charge posted successfully to guest folio.');
    }

    public function addPayment(Request $request, Folio $folio, RecordPaymentAction $action)
    {
        $validated = $request->validate([
            'method' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ]);

        $action->execute($folio, [
            'method' => $validated['method'],
            'amount' => number_format((float) $validated['amount'], 2, '.', ''),
            'reference' => $validated['reference'] ?? null,
            'bank_name' => $validated['bank_name'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'received_by' => auth()->id(),
        ]);

        return back()->with('success', 'Payment recorded successfully.');
    }

    public function voidItem(Request $request, Folio $folio, FolioItem $item, VoidFolioItemAction $action)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $action->execute($folio, $item, $validated['reason'], auth()->id());

        return back()->with('success', 'Line item voided successfully.');
    }

    public function close(Folio $folio)
    {
        if (!$folio->isSettled()) {
            return back()->with('error', 'Cannot close folio with an outstanding balance. Full payment must be recorded first.');
        }

        $folio->update([
            'status' => FolioStatusEnum::Closed->value,
            'closed_at' => Carbon::now(),
        ]);

        log_new("Folio #{$folio->folio_number} was officially settled and closed.");

        return back()->with('success', 'Folio successfully closed and finalized.');
    }

    public function generateInvoice(Folio $folio, GenerateInvoiceAction $action)
    {
        $invoice = $action->execute($folio);

        return redirect()->route('billing.invoices.show', $invoice->id)->with('success', "Invoice #{$invoice->invoice_number} generated.");
    }

    public function applyDiscount(Request $request, Folio $folio, ApplyFolioDiscountAction $action)
    {
        $role = auth()->user()?->role;
        if (! in_array($role, [RoleEnums::SuperAdministrator->value, RoleEnums::HotelManager->value, RoleEnums::Accountant->value], true)) {
            abort(403, 'Only Managers, Accountants, or Super Admins can apply folio discounts.');
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $action->execute($folio, (string) $validated['amount'], $validated['reason'], auth()->id());

        return back()->with('success', 'Folio discount applied and logged.');
    }

    public function recordRefund(Request $request, Folio $folio, RecordRefundAction $action)
    {
        $role = auth()->user()?->role;
        if (! in_array($role, [RoleEnums::SuperAdministrator->value, RoleEnums::HotelManager->value, RoleEnums::Accountant->value], true)) {
            abort(403, 'Only Managers, Accountants, or Super Admins can issue refunds.');
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string'],
            'reason' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:100'],
        ]);

        $action->execute($folio, [
            ...$validated,
            'approved_by' => auth()->id(),
        ]);

        return back()->with('success', 'Refund issued and logged to audit trail.');
    }
}
