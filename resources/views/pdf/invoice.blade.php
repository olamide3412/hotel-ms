<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1e293b; margin: 0; padding: 24px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 18px; }
        .title { font-size: 20px; font-weight: bold; color: #0f172a; margin: 0; }
        .muted { color: #64748b; font-size: 11px; }
        .meta-table { width: 100%; margin-bottom: 18px; border-collapse: collapse; }
        .meta-table td { vertical-align: top; width: 50%; }
        table.items { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        table.items th { background: #0f172a; color: #fff; text-align: left; padding: 8px; font-size: 11px; }
        table.items td { border-bottom: 1px solid #e2e8f0; padding: 8px; }
        .right { text-align: right; }
        .totals { width: 45%; margin-left: auto; border-collapse: collapse; }
        .totals td { padding: 5px 8px; }
        .totals tr.grand td { font-weight: bold; font-size: 14px; border-top: 2px solid #0f172a; border-bottom: 2px solid #0f172a; }
        .footer { margin-top: 32px; font-size: 10px; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 10px; }
    </style>
</head>
<body>
    <table class="meta-table" style="border-bottom: 2px solid #0f172a; padding-bottom: 12px;">
        <tr>
            <td>
                <div class="title">{{ $invoice->hotel?->name ?? 'Hotel MS' }}</div>
                <div class="muted">{{ $invoice->hotel?->address }}</div>
                <div class="muted">{{ $invoice->hotel?->phone }} | {{ $invoice->hotel?->email }}</div>
                @if($invoice->hotel?->tax_id)
                    <div class="muted"><strong>FIRS TIN:</strong> {{ $invoice->hotel->tax_id }}</div>
                @endif
            </td>
            <td class="right">
                <div class="title">TAX INVOICE</div>
                <div><strong>Invoice #:</strong> {{ $invoice->invoice_number }}</div>
                <div class="muted">Issued: {{ optional($invoice->issued_at)->format('d/m/Y H:i') }}</div>
                <div class="muted">Folio #: {{ $invoice->folio?->folio_number }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td>
                <strong>Billed To:</strong><br>
                {{ $invoice->folio?->guest?->full_name ?? 'Guest' }}<br>
                <span class="muted">{{ $invoice->folio?->guest?->phone }}</span><br>
                <span class="muted">{{ $invoice->folio?->guest?->email }}</span>
            </td>
            <td class="right">
                @if($invoice->folio?->reservation)
                    <strong>Stay Details:</strong><br>
                    Room {{ $invoice->folio->reservation->room?->room_number ?? 'TBA' }} ({{ $invoice->folio->reservation->roomType?->name }})<br>
                    <span class="muted">
                        {{ optional($invoice->folio->reservation->arrival_date)->format('d/m/Y') }} -
                        {{ optional($invoice->folio->reservation->departure_date)->format('d/m/Y') }}
                    </span>
                @endif
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Qty</th>
                <th class="right">Unit Price (NGN)</th>
                <th class="right">Amount (NGN)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->folio?->activeItems ?? [] as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">&#8358;{{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="right">&#8358;{{ number_format((float) $item->amount, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $totalCharges = (float) ($invoice->folio?->totalCharges() ?? 0);
        $totalPayments = (float) ($invoice->folio?->totalPayments() ?? 0);
        $balance = max(0, $totalCharges - $totalPayments);
    @endphp

    <table class="totals">
        <tr>
            <td>Total Charges (incl. Taxes):</td>
            <td class="right">&#8358;{{ number_format($totalCharges, 2) }}</td>
        </tr>
        <tr>
            <td>Payments Received:</td>
            <td class="right">-&#8358;{{ number_format($totalPayments, 2) }}</td>
        </tr>
        <tr class="grand">
            <td>Balance Due:</td>
            <td class="right">&#8358;{{ number_format($balance, 2) }}</td>
        </tr>
    </table>

    <div class="footer">
        Thank you for staying with {{ $invoice->hotel?->name ?? 'us' }}. All amounts are in Nigerian Naira (NGN).
    </div>
</body>
</html>

