# Route / Controller / Inertia Page Map

All routes below are Inertia-driven web routes (`routes/web.php`, grouped/prefixed by module) unless marked `[api]`. Apply `auth`, `verified`, and `EnsureActiveHotelSelected` middleware to all tenant-scoped groups. Apply role/permission middleware or in-controller Policy checks per route as defined in `requirements.md` §Roles.

Naming convention: `module.resource.action`, RESTful where possible.

## Dashboard
```
GET  /dashboard                         dashboard                → Pages/Dashboard.vue
```

## Front Desk
```
GET    /front-desk/rooms                frontdesk.rooms.index    → Pages/FrontDesk/RoomBoard.vue
GET    /front-desk/reservations         frontdesk.reservations.index  → Pages/FrontDesk/Reservations/Index.vue
GET    /front-desk/reservations/create  frontdesk.reservations.create → Pages/FrontDesk/Reservations/Create.vue
POST   /front-desk/reservations         frontdesk.reservations.store
GET    /front-desk/reservations/{r}     frontdesk.reservations.show   → Pages/FrontDesk/Reservations/Show.vue
PUT    /front-desk/reservations/{r}     frontdesk.reservations.update
POST   /front-desk/reservations/{r}/check-in    frontdesk.reservations.checkin
POST   /front-desk/reservations/{r}/check-out   frontdesk.reservations.checkout
POST   /front-desk/reservations/{r}/cancel      frontdesk.reservations.cancel
POST   /front-desk/reservations/{r}/room-move   frontdesk.reservations.roommove   [P2]
GET    /front-desk/guests               frontdesk.guests.index    → Pages/FrontDesk/Guests/Index.vue
GET    /front-desk/guests/{g}           frontdesk.guests.show     → Pages/FrontDesk/Guests/Show.vue
```

## Billing
```
GET    /billing/folios/{folio}          billing.folios.show       → Pages/Billing/FolioShow.vue
POST   /billing/folios/{folio}/charges  billing.folios.addCharge
POST   /billing/folios/{folio}/void/{item}  billing.folios.voidItem
POST   /billing/folios/{folio}/payments billing.folios.addPayment
GET    /billing/invoices/{invoice}      billing.invoices.show     → Pages/Billing/InvoiceShow.vue
GET    /billing/invoices/{invoice}/pdf  billing.invoices.pdf
POST   /billing/payments/paystack/init      billing.paystack.init
POST   /billing/payments/paystack/webhook   billing.paystack.webhook   [api, unauthenticated, signature-verified]
POST   /billing/payments/flutterwave/init   billing.flutterwave.init
POST   /billing/payments/flutterwave/webhook billing.flutterwave.webhook [api, unauthenticated, signature-verified]
```

## POS
```
GET    /pos/{outlet}                    pos.outlet.show           → Pages/Pos/OutletFloor.vue (PosLayout)
GET    /pos/{outlet}/orders/new         pos.orders.create         → Pages/Pos/OrderBuilder.vue
POST   /pos/{outlet}/orders             pos.orders.store
POST   /pos/orders/{order}/items        pos.orders.addItem
DELETE /pos/orders/{order}/items/{item} pos.orders.removeItem
POST   /pos/orders/{order}/fire         pos.orders.fireToKitchen
POST   /pos/orders/{order}/settle       pos.orders.settle
GET    /pos/menu                        pos.menu.index            → Pages/Pos/Menu/Index.vue  (admin/manager)
POST   /pos/menu/items                  pos.menu.items.store
PUT    /pos/menu/items/{item}           pos.menu.items.update
POST   /pos/menu/items/{item}/toggle    pos.menu.items.toggleAvailability
```

## Kitchen (KDS)
```
GET    /kitchen/{station}               kitchen.station.show      → Pages/Kitchen/Board.vue (KitchenLayout)
POST   /kitchen/tickets/{item}/ack      kitchen.tickets.acknowledge
POST   /kitchen/tickets/{item}/ready    kitchen.tickets.ready
POST   /kitchen/tickets/{item}/served   kitchen.tickets.served
```

## Housekeeping
```
GET    /housekeeping/board              housekeeping.board        → Pages/Housekeeping/Board.vue
GET    /housekeeping/my-tasks           housekeeping.myTasks      → Pages/Housekeeping/MyTasks.vue (housekeeper mobile view)
POST   /housekeeping/tasks              housekeeping.tasks.store
POST   /housekeeping/tasks/{task}/assign housekeeping.tasks.assign
POST   /housekeeping/tasks/{task}/status housekeeping.tasks.updateStatus
POST   /housekeeping/tasks/{task}/verify housekeeping.tasks.verify   (supervisor sign-off)
```

## Inventory
```
GET    /inventory/stock                 inventory.stock.index     → Pages/Inventory/Stock/Index.vue
POST   /inventory/stock                 inventory.stock.store
POST   /inventory/stock/{item}/adjust   inventory.stock.adjust
GET    /inventory/suppliers             inventory.suppliers.index → Pages/Inventory/Suppliers/Index.vue
GET    /inventory/purchase-orders       inventory.po.index        → Pages/Inventory/PurchaseOrders/Index.vue
GET    /inventory/purchase-orders/create inventory.po.create      → Pages/Inventory/PurchaseOrders/Create.vue
POST   /inventory/purchase-orders       inventory.po.store
POST   /inventory/purchase-orders/{po}/receive inventory.po.receive
```

## HR / Staff
```
GET    /hr/employees                    hr.employees.index        → Pages/Hr/Employees/Index.vue
GET    /hr/employees/create             hr.employees.create       → Pages/Hr/Employees/Create.vue
POST   /hr/employees                    hr.employees.store
GET    /hr/employees/{e}                hr.employees.show         → Pages/Hr/Employees/Show.vue
PUT    /hr/employees/{e}                hr.employees.update
GET    /hr/departments                  hr.departments.index      → Pages/Hr/Departments/Index.vue
GET    /hr/shifts                       hr.shifts.index           → Pages/Hr/Shifts/Index.vue
POST   /hr/shifts/assign                hr.shifts.assign
GET    /hr/leave-requests               hr.leave.index            → Pages/Hr/Leave/Index.vue
POST   /hr/leave-requests               hr.leave.store
POST   /hr/leave-requests/{lr}/approve  hr.leave.approve
POST   /hr/leave-requests/{lr}/reject   hr.leave.reject
```

## Attendance & Payroll
```
GET    /attendance                      attendance.index          → Pages/Attendance/Index.vue
POST   /attendance/clock-in             attendance.clockIn
POST   /attendance/clock-out            attendance.clockOut
GET    /attendance/report               attendance.report         → Pages/Attendance/Report.vue
GET    /payroll/runs                    payroll.runs.index        → Pages/Payroll/Runs/Index.vue
GET    /payroll/runs/create             payroll.runs.create       → Pages/Payroll/Runs/Create.vue
POST   /payroll/runs                    payroll.runs.store
POST   /payroll/runs/{run}/approve      payroll.runs.approve
GET    /payroll/payslips/{slip}/pdf     payroll.payslips.pdf
```

## Reports
```
GET    /reports/daily-revenue           reports.dailyRevenue      → Pages/Reports/DailyRevenue.vue
GET    /reports/occupancy               reports.occupancy         → Pages/Reports/Occupancy.vue
GET    /reports/expenses                reports.expenses          → Pages/Reports/Expenses.vue
POST   /reports/expenses                reports.expenses.store
GET    /reports/audit-log               reports.auditLog          → Pages/Reports/AuditLog.vue
GET    /reports/{report}/export         reports.export            (excel/pdf, query param ?format=)
```

## Admin / Settings
```
GET    /branches                        admin.hotels.index        → Pages/Admin/Hotels/Index.vue  (Super Admin)
POST   /branches                        admin.hotels.store
PUT    /branches/{hotel}                admin.hotels.update
PATCH  /branches/{hotel}/toggle-status  admin.hotels.toggle-status
POST   /hotel/switch                    hotel.switch              (Super Admin property switcher)
GET    /users                           admin.users.index         → Pages/Admin/Users/Index.vue
POST   /users                           admin.users.store
PUT    /users/{user}                    admin.users.update
PATCH  /users/{user}/toggle-status      admin.users.toggle-status
PUT    /users/{user}/reset-password     admin.users.reset-password
DELETE /users/{user}                    admin.users.destroy
GET    /settings                        admin.settings.index      → Pages/Admin/Settings/Index.vue
POST   /settings                        admin.settings.update
GET    /logs                            log.index                 → Pages/Auth/Logs/Index.vue
```

## Guest Portal [P2, public + guest-auth]
```
GET    /book/{hotel:slug}               guest.booking.search       → Pages/Guest/Search.vue  (GuestLayout)
POST   /book/{hotel:slug}/reserve       guest.booking.reserve
GET    /guest/login                     guest.auth.login
GET    /guest/my-stay                   guest.myStay               → Pages/Guest/MyStay.vue
```

## Realtime Channels (Broadcasting, not HTTP routes)
```
private-hotel.{hotelId}.kitchen         — new/updated pos_order_items for KDS
private-hotel.{hotelId}.room-status     — room status changes for Room Board / Housekeeping Board
```

---

**Agent note:** this map is a target, not gospel — if implementation reveals a cleaner resource grouping, adjust, but keep the `module.resource.action` naming convention and keep controllers thin per `README.md` §3.
