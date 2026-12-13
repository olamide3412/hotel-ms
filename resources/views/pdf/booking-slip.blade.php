<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Slip — {{ $reservation->reservation_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #111827; font-size: 12px; margin: 0; padding: 24px; }
        .header { border-bottom: 2px solid #111827; padding-bottom: 14px; margin-bottom: 18px; }
        .hotel-name { font-size: 20px; font-weight: 800; margin: 0; }
        .meta { color: #4b5563; font-size: 11px; margin-top: 4px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 6px; font-weight: 700; font-size: 11px; text-transform: uppercase; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .ref-box { background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 8px; padding: 12px 16px; margin-bottom: 18px; }
        .ref-label { font-size: 10px; text-transform: uppercase; color: #6b7280; font-weight: 700; }
        .ref-code { font-size: 18px; font-weight: 900; letter-spacing: 1px; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { background: #f9fafb; font-size: 10px; text-transform: uppercase; color: #6b7280; }
        .right { text-align: right; }
        .total-row td { font-weight: 800; font-size: 14px; border-top: 2px solid #111827; border-bottom: none; }
        .policy { background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 14px; font-size: 11px; color: #78350f; }
        .footer { margin-top: 22px; font-size: 10px; color: #6b7280; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <div class="hotel-name">{{ $hotel->name }}</div>
        <div class="meta">{{ $hotel->address }} &middot; {{ $hotel->phone }} &middot; {{ $hotel->email }}</div>
    </div>

    <div class="ref-box">
        <div class="ref-label">Booking Confirmation Slip — Present at Reception</div>
        <div class="ref-code">{{ $reservation->reservation_number }}</div>
        <div style="margin-top: 6px;">
            <span class="badge">{{ strtoupper(str_replace('_', ' ', $reservation->status->value)) }}</span>
            @if($folio)
                <span style="margin-left: 10px; font-size: 11px; color: #4b5563;">Folio #: <strong>{{ $folio->folio_number }}</strong></span>
            @endif
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Guest &amp; Stay Information</th>
                <th class="right">Details</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Guest Name</td>
                <td class="right"><strong>{{ $reservation->guest?->full_name }}</strong></td>
            </tr>
            <tr>
                <td>Contact</td>
                <td class="right">{{ $reservation->guest?->phone }} &middot; {{ $reservation->guest?->email }}</td>
            </tr>
            <tr>
                <td>Room Category</td>
                <td class="right"><strong>{{ $reservation->roomType?->name }}</strong></td>
            </tr>
            <tr>
                <td>Check-In Date</td>
                <td class="right"><strong>{{ \Carbon\Carbon::parse($reservation->arrival_date)->format('D, M j, Y') }}</strong> (from {{ $hotel->check_in_time ?: '14:00' }})</td>
            </tr>
            <tr>
                <td>Check-Out Date</td>
                <td class="right"><strong>{{ \Carbon\Carbon::parse($reservation->departure_date)->format('D, M j, Y') }}</strong> (by {{ $hotel->check_out_time ?: '12:00' }})</td>
            </tr>
            <tr>
                <td>Duration &amp; Guests</td>
                <td class="right">{{ $reservation->nights_count }} Night(s) &middot; {{ $reservation->adults }} Adult(s), {{ $reservation->children }} Child(ren)</td>
            </tr>
            @if($folio)
                <tr>
                    <td>Total Charges</td>
                    <td class="right">NGN {{ number_format((float) $folio->totalCharges(), 2) }}</td>
                </tr>
                <tr>
                    <td>Amount Paid</td>
                    <td class="right">NGN {{ number_format((float) $folio->totalPayments(), 2) }}</td>
                </tr>
                <tr class="total-row">
                    <td>Balance Due</td>
                    <td class="right">NGN {{ number_format((float) $folio->balance(), 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="policy">
        <strong>Check-In / Check-Out &amp; Policy:</strong>
        Standard check-in is from {{ $hotel->check_in_time ?: '14:00' }} and check-out is by {{ $hotel->check_out_time ?: '12:00' }}.
        {{ $hotel->booking_policy ?: 'Free cancellation up to 24 hours before arrival. Refundable caution fees are returned upon room inspection at checkout.' }}
    </div>

    <div class="footer">
        Generated on {{ now('Africa/Lagos')->format('M j, Y g:i A') }} (WAT) &middot; {{ $hotel->name }}
    </div>
</body>
</html>
