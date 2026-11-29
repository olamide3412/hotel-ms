<?php

namespace App\Support;

use JsonSerializable;
use Stringable;

class Money implements JsonSerializable, Stringable
{
    protected string $amount;

    public function __construct(float|int|string $amount = '0.00')
    {
        $this->amount = number_format((float) str_replace(',', '', (string) $amount), 2, '.', '');
    }

    public static function of(float|int|string $amount): self
    {
        return new self($amount);
    }

    public static function fromNaira(float|int|string $naira): self
    {
        return new self($naira);
    }

    /**
     * Isolated helper for converting integer kobo from external gateways (Paystack/Flutterwave).
     */
    public static function fromKobo(int $kobo): self
    {
        return new self(bcdiv((string) $kobo, '100', 2));
    }

    public static function zero(): self
    {
        return new self('0.00');
    }

    public function amount(): string
    {
        return $this->amount;
    }

    public function toNaira(): float
    {
        return (float) $this->amount;
    }

    /**
     * Isolated helper for exporting to external gateways requiring smallest currency unit.
     */
    public function toKobo(): int
    {
        return (int) round(((float) $this->amount) * 100);
    }

    public function add(Money|float|int|string $other): self
    {
        $val = $other instanceof Money ? $other->amount() : (string) (new self($other))->amount();
        return new self(bcadd($this->amount, $val, 2));
    }

    public function subtract(Money|float|int|string $other): self
    {
        $val = $other instanceof Money ? $other->amount() : (string) (new self($other))->amount();
        return new self(bcsub($this->amount, $val, 2));
    }

    public function multiply(float|int|string $multiplier): self
    {
        return new self(bcmul($this->amount, (string) $multiplier, 2));
    }

    public function divide(float|int|string $divisor): self
    {
        if ((float) $divisor == 0) {
            return new self('0.00');
        }
        return new self(bcdiv($this->amount, (string) $divisor, 2));
    }

    /**
     * Calculate percentage using basis points (e.g. 750 bps = 7.5%, 1000 bps = 10%)
     */
    public function calculateBps(int $bps): self
    {
        $multiplier = bcdiv((string) $bps, '10000', 6);
        return new self(bcmul($this->amount, $multiplier, 2));
    }

    public static function basisPointsOf(float|int|string $amount, int $bps): string
    {
        $m = new self($amount);
        return $m->calculateBps($bps)->amount();
    }

    public function format(): string
    {
        return '₦' . number_format((float) $this->amount, 2);
    }

    public function __toString(): string
    {
        return $this->amount;
    }

    public function jsonSerialize(): array
    {
        return [
            'amount' => $this->amount,
            'formatted' => $this->format(),
        ];
    }
}
