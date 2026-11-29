<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Guest Registration Card - {{ $reservation->reservation_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #0f172a; margin: 0; padding: 24px; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 18px; }
        .title { font-size: 18px; font-weight: bold; }
        .muted { color: #64748b; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        td { padding: 8px; border: 1px solid #cbd5e1; }
        .label { font-weight: bold; background: #f8fafc; width: 25%; }
        .sig-box { margin-top: 32px; width: 100%; }
        .sig-box td { border: none; padding-top: 28px; width: 50%; }
        .line { border-top: 1px solid #0f172a; width: 80%; padding-top: 4px; font-size: 11px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $reservation->hotel?->name ?? 'Hotel MS' }} — GUEST REGISTRATION CARD</div>
        <div class="muted">{{ $reservation->hotel?->address }} | {{ $reservation->hotel?->phone }}</div>
    </div>

    <table>
        <tr>
            <td class="label">Reservation #</td>
            <td>{{ $reservation->reservation_number }}</td>
            <td class="label">Room Assigned</td>
            <td>{{ $reservation->room?->room_number ?? 'TBA' }} ({{ $reservation->roomType?->name }})</td>
        </tr>
        <tr>
            <td class="label">Guest Full Name</td>
            <td>{{ $reservation->guest?->full_name }}</td>
            <td class="label">Phone Number</td>
            <td>{{ $reservation->guest?->phone }}</td>
        </tr>
        <tr>
            <td class="label">Email</td>
            <td>{{ $reservation->guest?->email ?? 'N/A' }}</td>
            <td class="label">Nationality</td>
            <td>{{ $reservation->guest?->nationality ?? 'Nigerian' }}</td>
        </tr>
        <tr>
            <td class="label">ID Type &amp; Number</td>
            <td>{{ strtoupper($reservation->guest?->id_type?->value ?? $reservation->guest?->id_type ?? 'NIN') }} — {{ $reservation->guest?->id_number ?? 'Pending Verification' }}</td>
            <td class="label">Nightly Rate</td>
            <td>&#8358;{{ number_format((float) $reservation->rate_applied, 2) }}</td>
        </tr>
        <tr>
            <td class="label">Arrival Date</td>
            <td>{{ optional($reservation->arrival_date)->format('d/m/Y') }}</td>
            <td class="label">Departure Date</td>
            <td>{{ optional($reservation->departure_date)->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td class="label">Address</td>
            <td colspan="3">{{ $reservation->guest?->address ?? 'N/A' }}</td>
        </tr>
    </table>

    <p class="muted">
        I agree to abide by the hotel's terms and conditions and accept financial responsibility for all charges incurred during my stay.
    </p>

    <table class="sig-box">
        <tr>
            <td><div class="line">Guest Signature &amp; Date</div></td>
            <td><div class="line">Front Desk Officer Signature</div></td>
        </tr>
    </table>
</body>
</html>

