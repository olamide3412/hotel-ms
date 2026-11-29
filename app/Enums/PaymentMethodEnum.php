<?php

namespace App\Enums;

enum PaymentMethodEnum: string
{
    case Cash = 'cash';
    case CardTerminal = 'card_terminal';
    case BankTransfer = 'bank_transfer';
    case Paystack = 'paystack';
    case Flutterwave = 'flutterwave';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::CardTerminal => 'Card (POS Terminal)',
            self::BankTransfer => 'Direct Bank Transfer',
            self::Paystack => 'Paystack Online',
            self::Flutterwave => 'Flutterwave Online',
        };
    }
}
