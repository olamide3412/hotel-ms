<?php

namespace App\Enums;

enum PosSettlementMethodEnum: string
{
    case Cash = 'cash';
    case CardTerminal = 'card_terminal';
    case BankTransfer = 'bank_transfer';
    case RoomCharge = 'room_charge';
    case Paystack = 'paystack';
    case Flutterwave = 'flutterwave';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::CardTerminal => 'POS Card Terminal',
            self::BankTransfer => 'Bank Transfer',
            self::RoomCharge => 'Bill to Room (Folio)',
            self::Paystack => 'Paystack',
            self::Flutterwave => 'Flutterwave',
        };
    }
}
