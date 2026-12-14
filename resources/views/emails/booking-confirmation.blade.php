<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Confirmation — {{ $reservation->reservation_number }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color: #f4f4f7; margin: 0; padding: 24px; color: #1f2937;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; border: 1px solid #e5e7eb;">
        <div style="background: #13111c; color: #ffffff; padding: 24px 28px;">
            <div style="font-size: 12px; letter-spacing: 1px; text-transform: uppercase; color: #a78bfa; font-weight: 700;">
                {{ $hotel->name }}
            </div>
            <h1 style="margin: 6px 0 0; font-size: 22px; font-weight: 800;">
                Booking Confirmation
            </h1>
            <p style="margin: 6px 0 0; font-size: 13px; color: #cbc8dc;">
                Present your booking reference below at reception upon arrival.
            </p>
        </div>

        <div style="padding: 24px 28px; font-size: 14px; line-height: 1.6;">
            <p style="margin-top: 0;">Dear <strong>{{ $reservation->guest?->full_name ?: 'Valued Guest' }}</strong>,</p>
            <p>Thank you for choosing <strong>{{ $hotel->name }}</strong>. Here are your reservation details:</p>

            <table style="width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 13px;">
                <tr>
                    <td style="padding: 8px 0; color: #6b7280; border-bottom: 1px solid #f3f4f6;">Booking Reference</td>
                    <td style="padding: 8px 0; text-align: right; font-weight: 800; font-family: monospace; color: #059669; border-bottom: 1px solid #f3f4f6;">{{ $reservation->reservation_number }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #6b7280; border-bottom: 1px solid #f3f4f6;">Room Category</td>
                    <td style="padding: 8px 0; text-align: right; font-weight: 700; border-bottom: 1px solid #f3f4f6;">{{ $roomCount }} &times; {{ $reservation->roomType?->name }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #6b7280; border-bottom: 1px solid #f3f4f6;">Check-In</td>
                    <td style="padding: 8px 0; text-align: right; font-weight: 700; border-bottom: 1px solid #f3f4f6;">{{ \Carbon\Carbon::parse($reservation->arrival_date)->format('D, M j, Y') }} (from {{ $hotel->check_in_time ?: '14:00' }})</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #6b7280; border-bottom: 1px solid #f3f4f6;">Check-Out</td>
                    <td style="padding: 8px 0; text-align: right; font-weight: 700; border-bottom: 1px solid #f3f4f6;">{{ \Carbon\Carbon::parse($reservation->departure_date)->format('D, M j, Y') }} (by {{ $hotel->check_out_time ?: '12:00' }})</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #6b7280; border-bottom: 1px solid #f3f4f6;">Duration</td>
                    <td style="padding: 8px 0; text-align: right; font-weight: 700; border-bottom: 1px solid #f3f4f6;">{{ $reservation->nights_count }} {{ $reservation->nights_count === 1 ? 'Night' : 'Nights' }}</td>
                </tr>
                <tr>
                    <td style="padding: 10px 0; font-weight: 800;">{{ $totalDue <= 0.01 ? 'Payment Status' : 'Balance Due' }}</td>
                    @if($totalDue <= 0.01)
                        <td style="padding: 10px 0; text-align: right; font-weight: 900; font-size: 15px; color: #059669;">&#8358;0.00 (Paid in Full)</td>
                    @else
                        <td style="padding: 10px 0; text-align: right; font-weight: 900; font-size: 16px; color: #b91c1c;">&#8358;{{ number_format($totalDue, 2) }}</td>
                    @endif
                </tr>
            </table>

            @if($slipUrl)
                <div style="text-align: center; margin: 20px 0;">
                    <a href="{{ $slipUrl }}" style="display: inline-block; background: #7b00ff; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 999px; font-weight: 700; font-size: 13px;">
                        Download Printable Booking Slip (PDF)
                    </a>
                </div>
            @endif

            @if($hotel->booking_policy)
                <div style="background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 14px; font-size: 12px; color: #4b5563; margin-top: 16px;">
                    <strong>Booking &amp; Check-In Policy:</strong> {{ $hotel->booking_policy }}
                </div>
            @endif

            <p style="margin-top: 20px; font-size: 12px; color: #6b7280;">
                Need assistance? Contact us at {{ $hotel->phone ?: 'reception' }} or {{ $hotel->email ?: '' }}.<br>
                {{ $hotel->address }}
            </p>
        </div>
    </div>
</body>
</html>
