<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Billing\CashierReconciliationController;
use App\Http\Controllers\Billing\FolioController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\PaymentGatewayController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Housekeeping\HousekeepingController;
use App\Http\Controllers\Hr\AttendanceController;
use App\Http\Controllers\Hr\DepartmentController;
use App\Http\Controllers\Hr\EmployeeController;
use App\Http\Controllers\Hr\LeaveRequestController;
use App\Http\Controllers\Hr\ShiftController;
use App\Http\Controllers\Inventory\PurchaseOrderController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\SupplierController;
use App\Http\Controllers\Kitchen\KitchenController;
use App\Http\Controllers\Payroll\PayrollRunController;
use App\Http\Controllers\Payroll\PayrollSettingController;
use App\Http\Controllers\Payroll\PayslipController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Pos\MenuManagementController;
use App\Http\Controllers\Pos\PosController;
use App\Http\Controllers\FrontDesk\FloorController;
use App\Http\Controllers\FrontDesk\GuestController;
use App\Http\Controllers\FrontDesk\ReservationController;
use App\Http\Controllers\FrontDesk\RoomBoardController;
use App\Http\Controllers\FrontDesk\RoomController;
use App\Http\Controllers\FrontDesk\RoomTypeController;
use App\Http\Controllers\HotelController;
use App\Http\Controllers\HotelSwitchController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromoCodeController;
use App\Http\Controllers\Public\PublicBookingController;
use App\Http\Controllers\Public\PublicOrderController;
use App\Http\Controllers\Public\PublicStorefrontController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Public Hotel Storefront & Online Booking Portal
Route::get('/', [PublicStorefrontController::class, 'home'])->name('home');
Route::get('/h/{hotel:slug}', [PublicStorefrontController::class, 'home'])->name('storefront.branch');
Route::get('/menu', [PublicStorefrontController::class, 'menu'])->name('storefront.menu');
Route::get('/h/{hotel:slug}/menu', [PublicStorefrontController::class, 'menu'])->name('storefront.branch.menu');

// Public Booking, Lookup & Online F&B Order JSON Endpoints
Route::prefix('api/public/{hotel:slug}')->name('public.api.')->group(function () {
    Route::get('/availability', [PublicBookingController::class, 'checkAvailability'])->name('availability');
    Route::post('/bookings', [PublicBookingController::class, 'store'])->name('bookings.store');
    Route::post('/bookings/verify-payment', [PaymentGatewayController::class, 'verifyPublicCallback'])->name('bookings.verify-payment');
    Route::post('/lookup/reservation', [PublicBookingController::class, 'lookupReservation'])->name('lookup.reservation');
    Route::post('/lookup/receipts', [PublicBookingController::class, 'lookupReceipts'])->name('lookup.receipts');
    Route::post('/promo/validate', [PublicBookingController::class, 'validatePromo'])->name('promo.validate');
    Route::post('/orders', [PublicOrderController::class, 'store'])->name('orders.store');
    Route::post('/call-attendant', [PublicOrderController::class, 'callAttendant'])->name('call-attendant');
});

Route::get('/public/invoices/{invoice}/pdf', [PublicBookingController::class, 'downloadPublicInvoice'])
    ->middleware('signed')
    ->name('public.invoices.pdf');

Route::get('/public/bookings/{reservation}/slip', [PublicBookingController::class, 'downloadBookingSlip'])
    ->middleware('signed')
    ->name('public.bookings.slip');

Route::inertia('/login', 'Auth/Login')->name('login');
Route::post('/login', [AuthController::class, 'login']);

// Payment Gateway Webhooks (CSRF-exempt in bootstrap/app.php)
Route::post('/paystack/webhook', [PaymentGatewayController::class, 'paystackWebhook'])->name('webhooks.paystack');
Route::post('/flw-webhook', [PaymentGatewayController::class, 'flutterwaveWebhook'])->name('webhooks.flutterwave');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/hotel/switch', [HotelSwitchController::class, 'switch'])->name('hotel.switch');

    // Front Desk Routes
    // Front Desk & Reservations (Granular Per-Module Permissions)
    Route::prefix('front-desk')->name('frontdesk.')->group(function () {
        // Room Board
        Route::middleware('permission:frontdesk.room_board')->group(function () {
            Route::get('/rooms', [RoomBoardController::class, 'index'])->name('rooms.index');
            Route::patch('/rooms/{room}/status', [RoomBoardController::class, 'updateStatus'])->name('rooms.update-status');
        });

        // Rooms Management
        Route::middleware('permission:rooms.manage')->group(function () {
            Route::get('/rooms/manage', [RoomController::class, 'index'])->name('rooms.manage');
            Route::post('/rooms', [RoomController::class, 'store'])->name('rooms.store');
            Route::put('/rooms/{room}', [RoomController::class, 'update'])->name('rooms.update');
            Route::delete('/rooms/{room}', [RoomController::class, 'destroy'])->name('rooms.destroy');

            // Floors Directory (branch-scoped dropdown options for rooms)
            Route::post('/floors', [FloorController::class, 'store'])->name('floors.store');
            Route::put('/floors/{floor}', [FloorController::class, 'update'])->name('floors.update');
            Route::delete('/floors/{floor}', [FloorController::class, 'destroy'])->name('floors.destroy');
        });

        // Room Types (Read-only view vs Manage create/edit)
        Route::get('/room-types', [RoomTypeController::class, 'index'])
            ->middleware('permission:room_types.view,room_types.manage')
            ->name('room-types.index');

        Route::middleware('permission:room_types.manage')->group(function () {
            Route::post('/room-types', [RoomTypeController::class, 'store'])->name('room-types.store');
            Route::put('/room-types/{roomType}', [RoomTypeController::class, 'update'])->name('room-types.update');
        });

        // Reservations (Write actions before wildcard {reservation})
        Route::middleware('permission:reservations.manage')->group(function () {
            Route::get('/reservations/create', [ReservationController::class, 'create'])->name('reservations.create');
            Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
            Route::post('/reservations/{reservation}/check-in', [ReservationController::class, 'checkIn'])->name('reservations.checkin');
            Route::post('/reservations/{reservation}/check-out', [ReservationController::class, 'checkOut'])->name('reservations.checkout');
            Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');
            Route::post('/reservations/{reservation}/extend', [ReservationController::class, 'extendStay'])
                ->middleware('feature:stay_modifications')
                ->name('reservations.extend');
            Route::post('/reservations/{reservation}/early-checkout', [ReservationController::class, 'earlyCheckout'])
                ->middleware('feature:stay_modifications')
                ->name('reservations.early-checkout');
            Route::get('/reservations/{reservation}/registration-card', [ReservationController::class, 'registrationCard'])
                ->middleware('feature:stay_modifications')
                ->name('reservations.registration-card');
            Route::post('/reservations/{reservation}/sms', [ReservationController::class, 'sendConfirmationSms'])
                ->middleware('feature:sms_notifications')
                ->name('reservations.sms');
        });

        // Room Move / Transfer (Granular Permission)
        Route::post('/reservations/{reservation}/move-room', [ReservationController::class, 'moveRoom'])
            ->middleware('permission:reservations.move_room')
            ->name('reservations.move-room');

        // Reservations (Read)
        Route::middleware('permission:reservations.view,reservations.manage')->group(function () {
            Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
            Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
        });

        // Guests
        Route::middleware('permission:guests.manage')->group(function () {
            Route::get('/guests', [GuestController::class, 'index'])->name('guests.index');
            Route::get('/guests/search', [GuestController::class, 'search'])->name('guests.search');
            Route::post('/guests', [GuestController::class, 'store'])->name('guests.store');
            Route::put('/guests/{guest}', [GuestController::class, 'update'])->name('guests.update');
        });
    });

    // Billing & Folios
    Route::prefix('billing')->name('billing.')->group(function () {
        Route::middleware('permission:folio.manage')->group(function () {
            Route::get('/folios/{folio}', [FolioController::class, 'show'])->name('folios.show');
            Route::post('/folios/{folio}/charges', [FolioController::class, 'addCharge'])->name('folios.charges.store');
            Route::post('/folios/{folio}/payments', [FolioController::class, 'addPayment'])->name('folios.payments.store');
            Route::post('/folios/{folio}/close', [FolioController::class, 'close'])->name('folios.close');
            Route::post('/folios/{folio}/invoice', [FolioController::class, 'generateInvoice'])->name('folios.invoice');
            Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
            Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])
                ->middleware('feature:pdf_excel_exports')
                ->name('invoices.pdf');
            Route::post('/folios/{folio}/paystack/initialize', [PaymentGatewayController::class, 'initializePaystack'])
                ->middleware('feature:paystack')
                ->name('folios.paystack.init');
            Route::post('/folios/{folio}/flutterwave/initialize', [PaymentGatewayController::class, 'initializeFlutterwave'])
                ->middleware('feature:flutterwave')
                ->name('folios.flutterwave.init');
            Route::post('/folios/{folio}/discount', [FolioController::class, 'applyDiscount'])
                ->middleware('feature:refunds_discounts')
                ->name('folios.discount');
            Route::post('/folios/{folio}/refund', [FolioController::class, 'recordRefund'])
                ->middleware('feature:refunds_discounts')
                ->name('folios.refund');
        });

        // Voiding posted folio charges requires explicit granular permission
        Route::post('/folios/{folio}/items/{item}/void', [FolioController::class, 'voidItem'])
            ->middleware('permission:folio.void_charges')
            ->name('folios.items.void');

        Route::middleware(['permission:billing.reconciliation', 'feature:cashier_reconciliation'])->group(function () {
            Route::get('/reconciliation', [CashierReconciliationController::class, 'index'])->name('reconciliation.index');
            Route::post('/reconciliation', [CashierReconciliationController::class, 'store'])->name('reconciliation.store');
        });
    });

    // POS & Restaurant / Bar
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::middleware('permission:pos.access')->group(function () {
            Route::get('/', [PosController::class, 'index'])->name('index');
            Route::get('/outlets/{outlet}/terminal', [PosController::class, 'terminal'])->name('terminal');
            Route::post('/outlets/{outlet}/orders', [PosController::class, 'openOrder'])->name('orders.open');
            Route::post('/orders/{order}/items', [PosController::class, 'addItem'])->name('orders.items.add');
            Route::patch('/orders/{order}/items/{item}', [PosController::class, 'updateItemQuantity'])->name('orders.items.update');
            Route::delete('/orders/{order}/items/{item}', [PosController::class, 'removeItem'])->name('orders.items.remove');
            Route::post('/orders/{order}/fire', [PosController::class, 'fireToKitchen'])->name('orders.fire');
            Route::post('/orders/{order}/settle', [PosController::class, 'settle'])->name('orders.settle');
            Route::post('/items/{item}/toggle-availability', [PosController::class, 'toggleAvailability'])->name('items.toggle-availability');
        });

        Route::middleware('permission:pos.void_orders')->group(function () {
            Route::post('/orders/{order}/void', [PosController::class, 'voidOrder'])->name('orders.void');
            Route::post('/orders/{order}/split-settle', [PosController::class, 'splitSettle'])
                ->middleware('feature:pos_split_bill')
                ->name('orders.split-settle');
        });

        // Menu & Outlets Admin
        Route::middleware('permission:pos.menu_manage')->group(function () {
            Route::get('/menu', [MenuManagementController::class, 'index'])->name('menu.index');
            Route::post('/outlets', [MenuManagementController::class, 'storeOutlet'])->name('outlets.store');
            Route::put('/outlets/{outlet}', [MenuManagementController::class, 'updateOutlet'])->name('outlets.update');
            Route::post('/outlets/{outlet}/update', [MenuManagementController::class, 'updateOutlet'])->name('outlets.update-post');
            Route::patch('/outlets/{outlet}/toggle-status', [MenuManagementController::class, 'toggleOutletStatus'])->name('outlets.toggle-status');
            Route::delete('/outlets/{outlet}', [MenuManagementController::class, 'destroyOutlet'])->name('outlets.destroy');
            Route::post('/outlets/{outlet}/tables', [MenuManagementController::class, 'storeTable'])->name('outlets.tables.store');
            Route::delete('/tables/{table}', [MenuManagementController::class, 'destroyTable'])->name('tables.destroy');
            Route::post('/outlets/{outlet}/categories', [MenuManagementController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{category}', [MenuManagementController::class, 'updateCategory'])->name('categories.update');
            Route::delete('/categories/{category}', [MenuManagementController::class, 'destroyCategory'])->name('categories.destroy');
            Route::post('/categories/{category}/items', [MenuManagementController::class, 'storeMenuItem'])->name('menu-items.store');
            Route::put('/items/{item}', [MenuManagementController::class, 'updateMenuItem'])->name('menu-items.update');
            Route::delete('/items/{item}', [MenuManagementController::class, 'destroyMenuItem'])->name('menu-items.destroy');
        });
    });

    // Kitchen Display System (KDS)
    Route::prefix('kitchen')->name('kitchen.')->middleware('permission:kitchen.kds')->group(function () {
        Route::get('/', [KitchenController::class, 'index'])->name('index');
        Route::get('/poll', [KitchenController::class, 'poll'])->name('poll');
        Route::post('/orders/{order}/bump', [KitchenController::class, 'bumpTicket'])->name('orders.bump');
        Route::post('/items/{item}/bump', [KitchenController::class, 'bumpItem'])->name('items.bump');
        Route::post('/recall', [KitchenController::class, 'recall'])->name('recall');
    });

    // Housekeeping
    Route::prefix('housekeeping')->name('housekeeping.')->group(function () {
        Route::middleware('permission:housekeeping.board')->group(function () {
            Route::get('/board', [HousekeepingController::class, 'board'])->name('board');
            Route::post('/tasks', [HousekeepingController::class, 'store'])->name('tasks.store');
            Route::post('/tasks/{task}/assign', [HousekeepingController::class, 'assign'])->name('tasks.assign');
            Route::post('/tasks/{task}/verify', [HousekeepingController::class, 'verify'])->name('tasks.verify');
        });

        Route::get('/my-tasks', [HousekeepingController::class, 'myTasks'])
            ->middleware('permission:housekeeping.my_tasks')
            ->name('myTasks');

        Route::post('/tasks/{task}/status', [HousekeepingController::class, 'updateStatus'])
            ->middleware('permission:housekeeping.board,housekeeping.my_tasks')
            ->name('tasks.status');
    });

    // Inventory & Procurement
    Route::prefix('inventory')->name('inventory.')->group(function () {
        // Stock Items & Categories
        Route::middleware('permission:inventory.stock')->group(function () {
            Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
            Route::post('/stock', [StockController::class, 'store'])->name('stock.store');
            Route::post('/categories', [StockController::class, 'storeCategory'])->name('categories.store');
            Route::put('/stock/{stockItem}', [StockController::class, 'update'])->name('stock.update');
            Route::post('/stock/{stockItem}/adjust', [StockController::class, 'adjust'])->name('stock.adjust');
        });

        // Suppliers
        Route::middleware('permission:inventory.suppliers')->group(function () {
            Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
            Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        });

        // Purchase Orders
        Route::middleware('permission:inventory.purchase_orders')->group(function () {
            Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('po.index');
            Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('po.create');
            Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('po.store');
            Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('po.show');
            Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('po.receive');
        });
    });

    // Staff / HR
    Route::prefix('hr')->name('hr.')->group(function () {
        // Employees & Departments
        Route::middleware('permission:hr.employees')->group(function () {
            Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
            Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
            Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
            Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
            Route::post('/employees/{employee}/documents', [EmployeeController::class, 'uploadDocument'])
                ->middleware('feature:hr_documents')
                ->name('employees.documents.store');
            Route::delete('/employees/{employee}/documents/{document}', [EmployeeController::class, 'deleteDocument'])
                ->middleware('feature:hr_documents')
                ->name('employees.documents.destroy');

            Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
            Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
            Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        });

        // Shifts & Roster
        Route::middleware('permission:hr.shifts')->group(function () {
            Route::get('/shifts', [ShiftController::class, 'index'])->name('shifts.index');
            Route::post('/shifts', [ShiftController::class, 'store'])->name('shifts.store');
            Route::post('/shifts/assign', [ShiftController::class, 'assign'])->name('shifts.assign');
        });

        // Leave Requests
        Route::middleware('permission:hr.leave')->group(function () {
            Route::get('/leave-requests', [LeaveRequestController::class, 'index'])->name('leave.index');
            Route::post('/leave-requests', [LeaveRequestController::class, 'store'])->name('leave.store');
            Route::post('/leave-requests/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])->name('leave.approve');
            Route::post('/leave-requests/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])->name('leave.reject');
        });
    });

    // Attendance
    Route::prefix('attendance')->name('attendance.')->middleware('permission:attendance.manage')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::post('/clock-in', [AttendanceController::class, 'clockIn'])->name('clockIn');
        Route::post('/{attendanceRecord}/clock-out', [AttendanceController::class, 'clockOut'])->name('clockOut');
        Route::post('/mark-absent', [AttendanceController::class, 'markAbsent'])->name('markAbsent');
        Route::get('/report', [AttendanceController::class, 'report'])->name('report');
    });

    // Payroll
    Route::prefix('payroll')->name('payroll.')->middleware('permission:payroll.manage')->group(function () {
        Route::get('/runs', [PayrollRunController::class, 'index'])->name('runs.index');
        Route::get('/runs/create', [PayrollRunController::class, 'create'])->name('runs.create');
        Route::post('/runs', [PayrollRunController::class, 'store'])->name('runs.store');
        Route::get('/runs/{run}', [PayrollRunController::class, 'show'])->name('runs.show');
        Route::post('/runs/{run}/approve', [PayrollRunController::class, 'approve'])->name('runs.approve');
        Route::post('/runs/{run}/pay', [PayrollRunController::class, 'markPaid'])->name('runs.pay');

        Route::get('/payslips/{payslip}', [PayslipController::class, 'show'])->name('payslips.show');
        Route::get('/payslips/{payslip}/pdf', [PayslipController::class, 'downloadPdf'])
            ->middleware('feature:pdf_excel_exports')
            ->name('payslips.pdf');

        Route::get('/settings', [PayrollSettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [PayrollSettingController::class, 'update'])->name('settings.update');
    });

    // Reports & Accounting
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/daily-revenue', [ReportController::class, 'dailyRevenue'])
            ->middleware('permission:reports.daily_revenue')
            ->name('dailyRevenue');
        Route::get('/occupancy', [ReportController::class, 'occupancy'])
            ->middleware('permission:reports.occupancy')
            ->name('occupancy');
        Route::middleware('permission:reports.expenses')->group(function () {
            Route::get('/expenses', [ReportController::class, 'expenses'])->name('expenses');
            Route::post('/expenses', [ReportController::class, 'storeExpense'])->name('expenses.store');
        });
        Route::get('/audit-log', [ReportController::class, 'auditLog'])
            ->middleware('permission:reports.audit_log')
            ->name('auditLog');
        Route::get('/{report}/export', [ReportController::class, 'export'])
            ->middleware('permission:reports.daily_revenue,reports.occupancy,reports.expenses')
            ->name('export');
    });

    // Settings
    Route::middleware('permission:admin.settings')->group(function () {
        Route::get('/settings', [SettingController::class, 'index'])->name('admin.settings.index');
        Route::post('/settings/features', [SettingController::class, 'updateFeatures'])->name('admin.settings.features');
        Route::post('/settings/integrations', [SettingController::class, 'updateIntegrations'])->name('admin.settings.integrations');
        Route::post('/settings/promo-codes', [SettingController::class, 'storePromoCode'])->name('admin.settings.promo.store');
        Route::delete('/settings/promo-codes/{promoCode}', [SettingController::class, 'destroyPromoCode'])->name('admin.settings.promo.destroy');
        Route::post('/settings', [SettingController::class, 'update'])->name('admin.settings.update');
    });

    // Promo & Coupon Codes
    Route::prefix('promo-codes')->name('admin.promo-codes.')->middleware('permission:admin.promo_codes,admin.settings')->group(function () {
        Route::get('/', [PromoCodeController::class, 'index'])->name('index');
        Route::post('/', [PromoCodeController::class, 'store'])->name('store');
        Route::put('/{promoCode}', [PromoCodeController::class, 'update'])->name('update');
        Route::patch('/{promoCode}/toggle-status', [PromoCodeController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{promoCode}', [PromoCodeController::class, 'destroy'])->name('destroy');
    });

    // Color Themes
    Route::middleware('permission:admin.themes')->group(function () {
        Route::get('/themes', [ThemeController::class, 'index'])->name('admin.themes.index');
        Route::put('/themes', [ThemeController::class, 'update'])->name('admin.themes.update');
    });

    // Roles & Permissions Management
    Route::middleware('permission:admin.roles')->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->name('admin.roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->name('admin.roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('admin.roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('admin.roles.destroy');
    });

    // Staff & Access
    Route::middleware('permission:admin.users')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
        Route::post('/users', [UserController::class, 'store'])->name('admin.users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('admin.users.update');
        Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('admin.users.toggle-status');
        Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('admin.users.reset-password');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('admin.users.destroy');
    });

    // Hotel Branches & Properties
    Route::middleware('permission:admin.branches')->group(function () {
        Route::get('/branches', [HotelController::class, 'index'])->name('admin.hotels.index');
        Route::post('/branches', [HotelController::class, 'store'])->name('admin.hotels.store');
        Route::put('/branches/{hotel}', [HotelController::class, 'update'])->name('admin.hotels.update');
        Route::patch('/branches/{hotel}/toggle-status', [HotelController::class, 'toggleStatus'])->name('admin.hotels.toggle-status');
    });

    // Audit Logs
    Route::get('/logs', [LogController::class, 'index'])
        ->middleware('permission:admin.logs')
        ->name('log.index');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');
