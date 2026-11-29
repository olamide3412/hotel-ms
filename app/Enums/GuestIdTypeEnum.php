<?php

namespace App\Enums;

enum GuestIdTypeEnum: string
{
    case NIN = 'nin';
    case DriversLicense = 'drivers_license';
    case Passport = 'passport';
    case VotersCard = 'voters_card';
    case Other = 'other';
}
