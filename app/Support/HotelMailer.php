<?php

namespace App\Support;

use App\Models\Hotel;

class HotelMailer
{
    /**
     * Resolve the mailer name for a purpose channel ('reservations' or 'billing').
     * Falls back to the default application mailer if the dedicated mailbox is not configured.
     */
    public static function resolveMailer(string $channel): string
    {
        $username = config("mail.mailers.{$channel}.username");
        $host = config("mail.mailers.{$channel}.host");

        if (! empty($username) && ! empty($host)) {
            return $channel;
        }

        return (string) config('mail.default', 'log');
    }

    public static function fromAddress(string $channel): string
    {
        return (string) (
            config("mail.channels.{$channel}.from_address")
            ?: config("mail.mailers.{$channel}.username")
            ?: config('mail.from.address', 'hello@example.com')
        );
    }

    public static function fromName(string $channel, ?Hotel $hotel = null): string
    {
        $suffix = match ($channel) {
            'reservations' => 'Reservations',
            'billing' => 'Billing',
            default => '',
        };

        if ($hotel && ! empty($hotel->name)) {
            return trim("{$hotel->name} {$suffix}");
        }

        return (string) (
            config("mail.channels.{$channel}.from_name")
            ?: config('mail.from.name', config('app.name', 'Hotel MS'))
        );
    }

    public static function branchReplyTo(?Hotel $hotel): ?string
    {
        if (! $hotel || empty($hotel->email)) {
            return null;
        }

        $email = trim((string) $hotel->email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public static function branchBcc(string $channel, ?Hotel $hotel, ?string $recipientEmail = null): ?string
    {
        if (! filter_var(config("mail.channels.{$channel}.bcc_branch_email", false), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $branchEmail = self::branchReplyTo($hotel);
        if (! $branchEmail) {
            return null;
        }

        if ($recipientEmail && strtolower(trim($recipientEmail)) === strtolower($branchEmail)) {
            return null;
        }

        return $branchEmail;
    }
}
