{{ $hotel->name }} — Booking Confirmation
==================================================

Dear {{ $reservation->guest?->full_name ?: 'Valued Guest' }},

Thank you for choosing {{ $hotel->name }}. Here are your reservation details:

Booking Reference: {{ $reservation->reservation_number }}
Room Category:     {{ $roomCount }} x {{ $reservation->roomType?->name }}
Check-In:          {{ \Carbon\Carbon::parse($reservation->arrival_date)->format('D, M j, Y') }} (from {{ $hotel->check_in_time ?: '14:00' }})
Check-Out:         {{ \Carbon\Carbon::parse($reservation->departure_date)->format('D, M j, Y') }} (by {{ $hotel->check_out_time ?: '12:00' }})
Duration:          {{ $reservation->nights_count }} {{ $reservation->nights_count === 1 ? 'Night' : 'Nights' }}
@if($totalDue <= 0.01)
Payment Status:    Paid in Full (NGN 0.00 balance due)
@else
Balance Due:       NGN {{ number_format($totalDue, 2) }}
@endif

@if($slipUrl)
Download Printable Booking Slip (PDF):
{{ $slipUrl }}

@endif
@if($hotel->booking_policy)
Booking & Check-In Policy:
{{ $hotel->booking_policy }}

@endif
Please present your booking reference at reception upon arrival.

Need assistance? Contact us at {{ $hotel->phone ?: 'reception' }}{{ $hotel->email ? ' or ' . $hotel->email : '' }}.
{{ $hotel->address }}
