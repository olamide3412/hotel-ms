<?php

namespace App\Enums;

enum ExpenseCategoryEnum: string
{
    case GeneratorDiesel = 'generator_diesel';
    case WaterBorehole = 'water_borehole_maintenance';
    case Security = 'security_services';
    case WasteDisposal = 'waste_disposal';
    case FoodProvisions = 'food_provisions';
    case RepairsMaintenance = 'repairs_maintenance';
    case StaffWelfare = 'staff_welfare';
    case Utilities = 'utilities';
    case Marketing = 'marketing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::GeneratorDiesel => 'Diesel & Generator Fuel',
            self::WaterBorehole => 'Water & Borehole Maintenance',
            self::Security => 'Security & Guard Services',
            self::WasteDisposal => 'Waste Disposal & Sanitation',
            self::FoodProvisions => 'Food & Kitchen Provisions',
            self::RepairsMaintenance => 'Repairs & Property Maintenance',
            self::StaffWelfare => 'Staff Welfare & Meals',
            self::Utilities => 'Electricity (NEPA/DisCo) & Internet',
            self::Marketing => 'Marketing & Advertising',
            self::Other => 'Other Operating Expenses',
        };
    }
}
