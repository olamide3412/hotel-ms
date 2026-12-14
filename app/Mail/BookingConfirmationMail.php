<?php

namespace App\Mail;

use App\Models\Hotel;
use App\Models\Reservation;
use App\Support\HotelMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingConfirmationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public function __construct(
        public Hotel $hotel,
        public Reservation $reservation,
        public float $totalDue,
        public int $roomCount = 1,
        public ?string $slipUrl = null
    ) {
    }

    public function envelope(): Envelope
    {
        $fromAddress = HotelMailer::fromAddress('reservations');
        $fromName = HotelMailer::fromName('reservations', $this->hotel);
        $branchReplyTo = HotelMailer::branchReplyTo($this->hotel);

        return new Envelope(
            from: new Address($fromAddress, $fromName),
            replyTo: $branchReplyTo ? [new Address($branchReplyTo, $this->hotel->name)] : [],
            subject: "Booking Confirmation {$this->reservation->reservation_number} — {$this->hotel->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-confirmation',
            text: 'emails.booking-confirmation-text',
        );
    }
}
