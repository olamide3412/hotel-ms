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
use App\Http\Controllers\FrontDesk\GuestController;
use App\Http\Controllers\FrontDesk\ReservationController;
use App\Http\Controllers\FrontDesk\RoomBoardController;
use App\Http\Controllers\FrontDesk\RoomController;
use App\Http\Controllers\FrontDesk\RoomTypeController;
use App\Http\Controllers\HotelController;
use App\Http\Controllers\HotelSwitchController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
})->name('home');

Route::inertia('/login', 'Auth/Login')->name('login');
Route::post('/login', [AuthController::class, 'login']);

// Payment Gateway Webhooks (CSRF-exempt in bootstrap/app.php)
Route::post('/paystack/webhook', [PaymentGatewayController::class, 'paystackWebhook'])->name('webhooks.paystack');
Route::post('/flw-webhook', [PaymentGatewayController::class, 'flutterwaveWebhook'])->name('webhooks.flutterwave');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/hotel/switch', [HotelSwitchController::class, 'switch'])->name('hotel.switch');

    // Front Desk Routes
    Route::prefix('front-desk')->name('frontdesk.')->middleware('role:front desk')->group(function () {
        // Room Board
        Route::get('/rooms', [RoomBoardController::class, 'index'])->name('rooms.index');
        Route::patch('/rooms/{room}/status', [RoomBoardController::class, 'updateStatus'])->name('rooms.update-status');

        // Rooms Management
        Route::get('/rooms/manage', [RoomController::class, 'index'])->name('rooms.manage');
        Route::post('/rooms', [RoomController::class, 'store'])->name('rooms.store');
        Route::put('/rooms/{room}', [RoomController::class, 'update'])->name('rooms.update');
        Route::delete('/rooms/{room}', [RoomController::class, 'destroy'])->name('rooms.destroy');

        // Room Types
        Route::get('/room-types', [RoomTypeController::class, 'index'])->name('room-types.index');
        Route::post('/room-types', [RoomTypeController::class, 'store'])->name('room-types.store');
        Route::put('/room-types/{roomType}', [RoomTypeController::class, 'update'])->name('room-types.update');

        // Reservations
        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservations/create', [ReservationController::class, 'create'])->name('reservations.create');
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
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

        // Guests
        Route::get('/guests', [GuestController::class, 'index'])->name('guests.index');
        Route::get('/guests/search', [GuestController::class, 'search'])->name('guests.search');
        Route::post('/guests', [GuestController::class, 'store'])->name('guests.store');
        Route::put('/guests/{guest}', [GuestController::class, 'update'])->name('guests.update');
    });

    // Billing & Folios
    Route::prefix('billing')->name('billing.')->middleware('role:front desk,accountant')->group(function () {
        Route::get('/folios/{folio}', [FolioController::class, 'show'])->name('folios.show');
        Route::post('/folios/{folio}/charges', [FolioController::class, 'addCharge'])->name('folios.charges.store');
        Route::post('/folios/{folio}/payments', [FolioController::class, 'addPayment'])->name('folios.payments.store');
        Route::post('/folios/{folio}/items/{item}/void', [FolioController::class, 'voidItem'])->name('folios.items.void');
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
        Route::get('/reconciliation', [CashierReconciliationController::class, 'index'])
            ->middleware('feature:cashier_reconciliation')
            ->name('reconciliation.index');
        Route::post('/reconciliation', [CashierReconciliationController::class, 'store'])
            ->middleware('feature:cashier_reconciliation')
            ->name('reconciliation.store');
    });

    // POS & Restaurant / Bar
    Route::prefix('pos')->name('pos.')->middleware('role:pos cashier,front desk')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::get('/outlets/{outlet}/terminal', [PosController::class, 'terminal'])->name('terminal');
        Route::post('/outlets/{outlet}/orders', [PosController::class, 'openOrder'])->name('orders.open');
        Route::post('/orders/{order}/items', [PosController::class, 'addItem'])->name('orders.items.add');
        Route::patch('/orders/{order}/items/{item}', [PosController::class, 'updateItemQuantity'])->name('orders.items.update');
        Route::delete('/orders/{order}/items/{item}', [PosController::class, 'removeItem'])->name('orders.items.remove');
        Route::post('/orders/{order}/fire', [PosController::class, 'fireToKitchen'])->name('orders.fire');
        Route::post('/orders/{order}/void', [PosController::class, 'voidOrder'])->name('orders.void');
        Route::post('/orders/{order}/settle', [PosController::class, 'settle'])->name('orders.settle');
        Route::post('/orders/{order}/split-settle', [PosController::class, 'splitSettle'])
            ->middleware('feature:pos_split_bill')
            ->name('orders.split-settle');
        Route::post('/items/{item}/toggle-availability', [PosController::class, 'toggleAvailability'])->name('items.toggle-availability');

        // Menu & Outlets Admin
        Route::get('/menu', [MenuManagementController::class, 'index'])->name('menu.index');
        Route::post('/outlets', [MenuManagementController::class, 'storeOutlet'])->name('outlets.store');
        Route::put('/outlets/{outlet}', [MenuManagementController::class, 'updateOutlet'])->name('outlets.update');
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

    // Kitchen Display System (KDS)
    Route::prefix('kitchen')->name('kitchen.')->middleware('role:kitchen staff,pos cashier')->group(function () {
        Route::get('/', [KitchenController::class, 'index'])->name('index');
        Route::get('/poll', [KitchenController::class, 'poll'])->name('poll');
        Route::post('/orders/{order}/bump', [KitchenController::class, 'bumpTicket'])->name('orders.bump');
        Route::post('/items/{item}/bump', [KitchenController::class, 'bumpItem'])->name('items.bump');
        Route::post('/recall', [KitchenController::class, 'recall'])->name('recall');
    });

    // Housekeeping
    Route::prefix('housekeeping')->name('housekeeping.')->middleware('role:housekeeper,front desk')->group(function () {
        Route::get('/board', [HousekeepingController::class, 'board'])->name('board');
        Route::get('/my-tasks', [HousekeepingController::class, 'myTasks'])->name('myTasks');
        Route::post('/tasks', [HousekeepingController::class, 'store'])->name('tasks.store');
        Route::post('/tasks/{task}/assign', [HousekeepingController::class, 'assign'])->name('tasks.assign');
        Route::post('/tasks/{task}/status', [HousekeepingController::class, 'updateStatus'])->name('tasks.status');
        Route::post('/tasks/{task}/verify', [HousekeepingController::class, 'verify'])->name('tasks.verify');
    });

    // Inventory & Procurement
    Route::prefix('inventory')->name('inventory.')->middleware('role:store officer')->group(function () {
        // Stock Items & Categories
        Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
        Route::post('/stock', [StockController::class, 'store'])->name('stock.store');
        Route::post('/categories', [StockController::class, 'storeCategory'])->name('categories.store');
        Route::put('/stock/{stockItem}', [StockController::class, 'update'])->name('stock.update');
        Route::post('/stock/{stockItem}/adjust', [StockController::class, 'adjust'])->name('stock.adjust');

        // Suppliers
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');

        // Purchase Orders
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('po.index');
        Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('po.create');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('po.store');
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('po.show');
        Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('po.receive');
    });

    // Staff / HR
    Route::prefix('hr')->name('hr.')->middleware('role:hr officer')->group(function () {
        // Employees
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

        // Departments
        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');

        // Shifts & Roster
        Route::get('/shifts', [ShiftController::class, 'index'])->name('shifts.index');
        Route::post('/shifts', [ShiftController::class, 'store'])->name('shifts.store');
        Route::post('/shifts/assign', [ShiftController::class, 'assign'])->name('shifts.assign');

        // Leave Requests
        Route::get('/leave-requests', [LeaveRequestController::class, 'index'])->name('leave.index');
        Route::post('/leave-requests', [LeaveRequestController::class, 'store'])->name('leave.store');
        Route::post('/leave-requests/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])->name('leave.approve');
        Route::post('/leave-requests/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])->name('leave.reject');
    });

    // Attendance
    Route::prefix('attendance')->name('attendance.')->middleware('role:hr officer,front desk')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::post('/clock-in', [AttendanceController::class, 'clockIn'])->name('clockIn');
        Route::post('/{attendanceRecord}/clock-out', [AttendanceController::class, 'clockOut'])->name('clockOut');
        Route::post('/mark-absent', [AttendanceController::class, 'markAbsent'])->name('markAbsent');
        Route::get('/report', [AttendanceController::class, 'report'])->name('report');
    });

    // Payroll
    Route::prefix('payroll')->name('payroll.')->middleware('role:accountant')->group(function () {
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
    Route::prefix('reports')->name('reports.')->middleware('role:accountant')->group(function () {
        Route::get('/daily-revenue', [ReportController::class, 'dailyRevenue'])->name('dailyRevenue');
        Route::get('/occupancy', [ReportController::class, 'occupancy'])->name('occupancy');
        Route::get('/expenses', [ReportController::class, 'expenses'])->name('expenses');
        Route::post('/expenses', [ReportController::class, 'storeExpense'])->name('expenses.store');
        Route::get('/audit-log', [ReportController::class, 'auditLog'])->name('auditLog');
        Route::get('/{report}/export', [ReportController::class, 'export'])->name('export');
    });

    // Settings
    Route::get('/settings', [SettingController::class, 'index'])->name('admin.settings.index');
    Route::post('/settings/features', [SettingController::class, 'updateFeatures'])->name('admin.settings.features');
    Route::post('/settings/integrations', [SettingController::class, 'updateIntegrations'])->name('admin.settings.integrations');

    // Super Admin & Manager Routes
    Route::middleware(['super_admin'])->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
        Route::post('/users', [UserController::class, 'store'])->name('admin.users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('admin.users.update');
        Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('admin.users.toggle-status');
        Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('admin.users.reset-password');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('admin.users.destroy');

        Route::post('/settings', [SettingController::class, 'update'])->name('admin.settings.update');

        // Hotel Branches & Properties
        Route::get('/branches', [HotelController::class, 'index'])->name('admin.hotels.index');
        Route::post('/branches', [HotelController::class, 'store'])->name('admin.hotels.store');
        Route::put('/branches/{hotel}', [HotelController::class, 'update'])->name('admin.hotels.update');
        Route::patch('/branches/{hotel}/toggle-status', [HotelController::class, 'toggleStatus'])->name('admin.hotels.toggle-status');
    });

    // Audit Logs
    Route::get('/logs', [LogController::class, 'index'])->name('log.index');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');
