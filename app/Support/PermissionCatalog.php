<?php

namespace App\Support;

class PermissionCatalog
{
    /**
     * Map of hotel modules to their permissions with plain-English labels.
     */
    public const MODULES = [
        'Dashboard' => [
            'dashboard.view'            => 'View operational hotel back-office dashboard',
            'dashboard.view_financials' => 'View revenue trends, occupancy KPIs, and executive metrics',
        ],
        'Front Desk & Rooms' => [
            'frontdesk.room_board' => 'View and manage the live Room Board',
            'reservations.view'     => 'View guest reservations and booking schedule',
            'reservations.manage'   => 'Create, edit, check-in, check-out, extend, and cancel reservations',
            'reservations.move_room'=> 'Move or transfer a guest reservation to another available room',
            'guests.manage'        => 'View, create, and update guest profiles',
            'room_types.view'       => 'View room types, standard nightly rates, amenities, and photos (read-only)',
            'room_types.manage'     => 'Create and edit room types, nightly rates, amenities, and room photos',
            'rooms.manage'          => 'Manage physical room inventory and room statuses',
            'rooms.override_status' => 'Manually override Occupied rooms and set Out of Service status on the Room Board',
            'folio.manage'          => 'Post folio charges, record payments, apply discounts, and print invoices',
            'folio.void_charges'    => 'Void posted folio charges and line items',
        ],
        'POS & Kitchen' => [
            'pos.access'      => 'Operate Point of Sale (POS) terminals, open tickets, and take orders',
            'pos.menu_manage' => 'Create and edit POS outlets, menus, categories, and item photos',
            'pos.void_orders' => 'Void POS orders and perform split billing',
            'kitchen.kds'     => 'View and update Kitchen Display System (KDS) order queues',
        ],
        'Housekeeping' => [
            'housekeeping.board'    => 'View the Housekeeping Board and assign cleaning tasks',
            'housekeeping.my_tasks' => 'View and complete assigned room cleaning tasks',
        ],
        'Inventory & Procurement' => [
            'inventory.stock'           => 'View stock levels and record inventory adjustments',
            'inventory.purchase_orders' => 'Create, receive, and manage Purchase Orders',
            'inventory.suppliers'       => 'Manage vendor and supplier directory',
        ],
        'HR & Attendance' => [
            'hr.employees'      => 'View and manage employee profiles, departments, and documents',
            'hr.shifts'         => 'Create and assign work shifts and staff rosters',
            'hr.leave'          => 'Review, approve, and reject staff leave requests',
            'attendance.manage' => 'Clock staff in/out, mark absences, and view attendance reports',
        ],
        'Finance & Reports' => [
            'reports.daily_revenue'  => 'View and export Daily Revenue reports',
            'reports.occupancy'      => 'View and export Occupancy & RevPAR reports',
            'reports.expenses'       => 'Record expenses and view Profit & Loss (P&L) reports',
            'reports.audit_log'      => 'View financial audit logs',
            'billing.reconciliation' => 'Perform Cashier Shift Reconciliation',
            'payroll.manage'         => 'Run, approve, and pay staff payroll and download payslips',
        ],
        'Administration' => [
            'admin.branches'    => 'Create, edit, and manage hotel branches and properties',
            'admin.users'       => 'Create, edit, disable, and reset passwords for staff accounts',
            'admin.roles'       => 'Create, edit, and customize Roles & Permissions',
            'admin.logs'        => 'View system Activity Logs',
            'admin.themes'      => 'Customize Color Themes and brand palettes',
            'admin.promo_codes' => 'Manage online booking promo & coupon codes',
            'admin.settings'    => 'Manage hotel feature toggles, payment gateways, SMS, and settings',
        ],
    ];

    /**
     * Default role templates with their slug, description, and assigned permissions.
     */
    public const DEFAULT_ROLES = [
        'Super Administrator' => [
            'slug'        => 'super administrator',
            'is_system'   => true,
            'description' => 'Full unrestricted access across all hotel branches, financials, staff, roles, and system settings.',
            'permissions' => '__ALL__',
        ],
        'Hotel Manager' => [
            'slug'        => 'hotel manager',
            'is_system'   => true,
            'description' => 'Property-wide operational manager with access to front desk, POS, housekeeping, inventory, HR, finance, and settings.',
            'permissions' => [
                'dashboard.view', 'dashboard.view_financials',
                'frontdesk.room_board', 'reservations.view', 'reservations.manage', 'reservations.move_room', 'guests.manage', 'room_types.view', 'room_types.manage', 'rooms.manage', 'folio.manage', 'folio.void_charges',
                'pos.access', 'pos.menu_manage', 'pos.void_orders', 'kitchen.kds',
                'housekeeping.board', 'housekeeping.my_tasks',
                'inventory.stock', 'inventory.purchase_orders', 'inventory.suppliers',
                'hr.employees', 'hr.shifts', 'hr.leave', 'attendance.manage',
                'reports.daily_revenue', 'reports.occupancy', 'reports.expenses', 'reports.audit_log', 'billing.reconciliation', 'payroll.manage',
                'admin.logs', 'admin.themes', 'admin.promo_codes', 'admin.settings',
            ],
        ],
        'Administrator' => [
            'slug'        => 'administrator',
            'is_system'   => true,
            'description' => 'General hotel administrator with broad operational and settings visibility.',
            'permissions' => [
                'dashboard.view', 'dashboard.view_financials',
                'frontdesk.room_board', 'reservations.view', 'reservations.manage', 'reservations.move_room', 'guests.manage', 'room_types.view', 'room_types.manage', 'rooms.manage', 'folio.manage', 'folio.void_charges',
                'pos.access', 'pos.menu_manage', 'kitchen.kds',
                'housekeeping.board',
                'inventory.stock', 'inventory.purchase_orders', 'inventory.suppliers',
                'hr.employees', 'hr.shifts', 'hr.leave', 'attendance.manage',
                'reports.daily_revenue', 'reports.occupancy', 'reports.expenses', 'billing.reconciliation',
                'admin.logs', 'admin.promo_codes', 'admin.settings',
            ],
        ],
        'Front Desk' => [
            'slug'        => 'front desk',
            'is_system'   => false,
            'description' => 'Reception and guest services: room board, reservations, check-in/out, folio billing, POS, housekeeping status, and cashier shifts.',
            'permissions' => [
                'dashboard.view',
                'frontdesk.room_board', 'reservations.view', 'reservations.manage', 'reservations.move_room', 'guests.manage', 'room_types.view', 'rooms.manage', 'folio.manage',
                'pos.access',
                'housekeeping.board',
                'attendance.manage',
                'billing.reconciliation',
            ],
        ],
        'POS Cashier' => [
            'slug'        => 'pos cashier',
            'is_system'   => false,
            'description' => 'Restaurant, bar, and lounge cashier operating POS terminals, managing menus, and coordinating with the kitchen.',
            'permissions' => [
                'dashboard.view',
                'pos.access', 'pos.menu_manage', 'pos.void_orders', 'kitchen.kds',
            ],
        ],
        'Kitchen Staff' => [
            'slug'        => 'kitchen staff',
            'is_system'   => false,
            'description' => 'Kitchen and bar preparation team tracking and updating live KDS orders.',
            'permissions' => [
                'dashboard.view',
                'kitchen.kds',
            ],
        ],
        'Housekeeper' => [
            'slug'        => 'housekeeper',
            'is_system'   => false,
            'description' => 'Room attendants managing housekeeping status and completing assigned room cleaning tasks.',
            'permissions' => [
                'dashboard.view',
                'housekeeping.board', 'housekeeping.my_tasks',
            ],
        ],
        'Store Officer' => [
            'slug'        => 'store officer',
            'is_system'   => false,
            'description' => 'Inventory and procurement specialist managing stock levels, purchase orders, and suppliers.',
            'permissions' => [
                'dashboard.view',
                'inventory.stock', 'inventory.purchase_orders', 'inventory.suppliers',
            ],
        ],
        'HR Officer' => [
            'slug'        => 'hr officer',
            'is_system'   => false,
            'description' => 'Human resources manager handling employee records, shift rosters, leave requests, and staff attendance.',
            'permissions' => [
                'dashboard.view',
                'hr.employees', 'hr.shifts', 'hr.leave', 'attendance.manage',
            ],
        ],
        'Accountant' => [
            'slug'        => 'accountant',
            'is_system'   => false,
            'description' => 'Finance and accounting officer managing daily revenue, occupancy reports, expenses, P&L, reconciliation, and payroll.',
            'permissions' => [
                'dashboard.view', 'dashboard.view_financials',
                'folio.manage', 'folio.void_charges',
                'reports.daily_revenue', 'reports.occupancy', 'reports.expenses', 'reports.audit_log', 'billing.reconciliation', 'payroll.manage',
            ],
        ],
        'Staff' => [
            'slug'        => 'staff',
            'is_system'   => false,
            'description' => 'Basic hotel staff member with access to the dashboard and personal profile.',
            'permissions' => [
                'dashboard.view',
            ],
        ],
    ];

    /**
     * Get flat list of all permission names.
     */
    public static function allPermissionNames(): array
    {
        $all = [];
        foreach (self::MODULES as $perms) {
            foreach ($perms as $permName => $label) {
                $all[] = $permName;
            }
        }
        return $all;
    }

    /**
     * Resolve default permissions for a role slug (used for seeding and test fallbacks).
     */
    public static function defaultPermissionsForSlug(string $slug): array
    {
        $needle = strtolower(trim($slug));
        foreach (self::DEFAULT_ROLES as $template) {
            if ($template['slug'] === $needle) {
                return $template['permissions'] === '__ALL__'
                    ? self::allPermissionNames()
                    : $template['permissions'];
            }
        }

        return ['dashboard.view'];
    }
}
