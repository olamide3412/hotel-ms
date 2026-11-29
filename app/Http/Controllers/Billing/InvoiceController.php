<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Inertia\Inertia;

class InvoiceController extends Controller
{
    public function show(Invoice $invoice)
    {
        $invoice->load([
            'hotel',
            'issuedBy',
            'folio' => function ($query) {
                $query->with([
                    'guest',
                    'reservation.room',
                    'reservation.roomType',
                    'activeItems.postedBy',
                    'payments.receivedBy',
                ]);
            },
        ]);

        return Inertia::render('Billing/InvoiceShow', [
            'invoice' => $invoice,
        ]);
    }

    public function downloadPdf(Invoice $invoice)
    {
        $invoice->load([
            'hotel',
            'issuedBy',
            'folio' => function ($query) {
                $query->with([
                    'guest',
                    'reservation.room',
                    'reservation.roomType',
                    'activeItems',
                    'payments',
                ]);
            },
        ]);

        $pdf = Pdf::loadView('pdf.invoice', ['invoice' => $invoice])->setPaper('a4');

        return $pdf->download("Invoice-{$invoice->invoice_number}.pdf");
    }
}
