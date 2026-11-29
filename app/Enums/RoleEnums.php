<?php

namespace App\Enums;

enum RoleEnums: string
{
    case SuperAdministrator = 'super administrator';
    case HotelManager = 'hotel manager';
    case FrontDesk = 'front desk';
    case PosCashier = 'pos cashier';
    case KitchenStaff = 'kitchen staff';
    case Housekeeper = 'housekeeper';
    case StoreOfficer = 'store officer';
    case HrOfficer = 'hr officer';
    case Accountant = 'accountant';
    case Administrator = 'administrator';
    case Staff = 'staff';
}
