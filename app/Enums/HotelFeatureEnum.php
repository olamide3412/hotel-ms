<?php

namespace App\Enums;

enum HotelFeatureEnum: string
{
    case Paystack = 'paystack';
    case Flutterwave = 'flutterwave';
    case PdfExcelExports = 'pdf_excel_exports';
    case PosSplitBill = 'pos_split_bill';
    case StayModifications = 'stay_modifications';
    case NightlyAutoPosting = 'nightly_auto_posting';
    case RequireFrontDeskDeposit = 'require_front_desk_deposit';
    case RefundsDiscounts = 'refunds_discounts';
    case CashierReconciliation = 'cashier_reconciliation';
    case SmsNotifications = 'sms_notifications';
    case HrDocuments = 'hr_documents';
    case OnlineBooking = 'online_booking';
    case PayAtReception = 'pay_at_reception';
    case OnlineMenuOrdering = 'online_menu_ordering';
    case QrCodeScanner = 'qr_code_scanner';

    public function label(): string
    {
        return match ($this) {
            self::Paystack => 'Paystack Online Payments',
            self::Flutterwave => 'Flutterwave Online Payments',
            self::PdfExcelExports => 'PDF & Excel Report Exports',
            self::PosSplitBill => 'POS Split Billing & Modifiers',
            self::StayModifications => 'Stay Modifications & Reg. Cards',
            self::NightlyAutoPosting => 'Nightly Auto Room Posting',
            self::RequireFrontDeskDeposit => 'Require Deposit on Front Desk Booking',
            self::RefundsDiscounts => 'Folio Refunds & Discounts',
            self::CashierReconciliation => 'Cashier Shift Reconciliation',
            self::SmsNotifications => 'SMS Notifications (Termii / AT)',
            self::HrDocuments => 'HR Employee Document Uploads',
            self::OnlineBooking => 'Public Website & Online Booking',
            self::PayAtReception => 'Pay at Reception (Online Booking)',
            self::OnlineMenuOrdering => 'Public Menu & Online F&B Ordering',
            self::QrCodeScanner => 'Public QR / Barcode Scanner',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Paystack => 'Accept online card, bank transfer, and USSD payments via Paystack with webhook settlement.',
            self::Flutterwave => 'Accept online payments via Flutterwave checkout with automated webhook settlement.',
            self::PdfExcelExports => 'Generate downloadable PDF invoices, payslips, registration cards, and Excel/PDF reports.',
            self::PosSplitBill => 'Split restaurant/bar orders by item or guest count and add kitchen prep modifiers.',
            self::StayModifications => 'Extend guest stays, process early checkouts with folio adjustments, and print registration cards.',
            self::NightlyAutoPosting => 'Automatically post nightly room charges for checked-in guests via scheduled midnight audit.',
            self::RequireFrontDeskDeposit => 'Require Front Desk staff to collect the calculated stay cost upfront before saving a new guest reservation.',
            self::RefundsDiscounts => 'Allow managers/accountants to post audited folio refunds and manual discounts.',
            self::CashierReconciliation => 'End-of-shift cashier reconciliation comparing expected vs. actual cash, POS, and transfers.',
            self::SmsNotifications => 'Send booking confirmation SMS and leave/shift alerts via Termii or Africa\'s Talking.',
            self::HrDocuments => 'Upload and store employee contracts, ID copies, and compliance documents.',
            self::OnlineBooking => 'Serve the public hotel website at / with live room availability, caution fee, and online checkout.',
            self::PayAtReception => 'Allow online guests to choose "Pay at Reception" instead of requiring upfront Paystack or Flutterwave payment.',
            self::OnlineMenuOrdering => 'Allow guests to browse live POS menus at /menu and place room-service or walk-in orders.',
            self::QrCodeScanner => 'Show the camera QR / barcode Scan button on the public homepage and menu for quick item or code lookup.',
        };
    }

    public function category(): string
    {
        return match ($this) {
            self::Paystack, self::Flutterwave, self::PayAtReception, self::RefundsDiscounts, self::CashierReconciliation => 'Billing & Payments',
            self::PosSplitBill => 'POS & F&B',
            self::StayModifications, self::NightlyAutoPosting, self::RequireFrontDeskDeposit => 'Front Desk / PMS',
            self::PdfExcelExports => 'Reporting & Documents',
            self::SmsNotifications => 'Communications',
            self::HrDocuments => 'Human Resources',
            self::OnlineBooking, self::OnlineMenuOrdering, self::QrCodeScanner => 'Public Storefront & Online Booking',
        };
    }

    public static function defaults(): array
    {
        $defaults = [];
        foreach (self::cases() as $case) {
            $defaults[$case->value] = $case !== self::RequireFrontDeskDeposit;
        }
        return $defaults;
    }

    public static function catalog(): array
    {
        return array_map(fn (self $case) => [
            'key' => $case->value,
            'label' => $case->label(),
            'description' => $case->description(),
            'category' => $case->category(),
        ], self::cases());
    }
}

