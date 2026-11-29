# Requirements — Nigerian Hotel Management System

Status legend: **[P1]** = Phase 1 (MVP, must-have), **[P2]** = Phase 2 (post-MVP), **[P3]** = future/nice-to-have.

## 1. Actors / Roles

| Role | Description |
|---|---|
| Super Admin | Owns the account; manages all properties, billing, global settings |
| Property/Hotel Manager | Manages one property; full access within it |
| Front Desk Officer | Reservations, check-in/out, folio, guest records |
| POS Cashier | Restaurant/bar order-taking, settlement |
| Kitchen/Bar Staff | Views KDS, marks orders in-progress/ready |
| Housekeeping Supervisor | Assigns/reviews housekeeping tasks |
| Housekeeper | Views/updates assigned room tasks |
| Store/Inventory Officer | Manages stock, purchase orders, suppliers |
| HR Officer | Staff records, attendance, leave, payroll |
| Accountant | Reports, expenses, reconciliation, payroll approval |
| Guest (portal, P2) | Self-service booking, viewing own reservation/folio |

Roles are configurable per property (via `spatie/laravel-permission`), the above are the seeded defaults, not a hard limit.

---

## 2. Front Desk / Reservations (PMS) — [P1]

- Maintain room inventory: room number, floor, room type, capacity, base rate, status (Available, Occupied, Dirty, Clean, Out of Service, Maintenance).
- Room types with configurable base rates, amenities, max occupancy, and seasonal/weekend rate overrides.
- Create reservation: walk-in or advance booking; capture guest details (name, phone, email, ID type + number, address, nationality), arrival/departure dates, room type/room, number of guests, rate applied, deposit.
- Guest profile is a first-class, reusable entity — repeat guests are searchable by phone/name/ID and their history (past stays, preferences, outstanding balances) is visible at booking time.
- Booking statuses: Tentative, Confirmed, Checked-In, Checked-Out, No-Show, Cancelled.
- Check-in flow: assign/confirm room, capture ID, collect deposit, print registration card.
- Check-out flow: settle outstanding folio balance, print receipt, mark room "Dirty" (triggers housekeeping task).
- Walk-in vs reservation distinction retained in reporting.
- Room status board: live grid view of all rooms with color-coded status, click-through to room/booking detail.
- Rate plans: standard, corporate, long-stay/weekly discount — configurable per hotel.
- Extend-stay / early-checkout / room-change (room move) handling with folio adjustments and audit trail.
- Block/allot rooms for events (e.g., wedding room block) — [P2].
- Overbooking protection: system prevents double-booking a specific room for overlapping dates; supports *room-type* level overbooking buffer as an explicit configurable choice, not a bug.

## 3. Billing & Folio — [P1]

- Each booking has one master folio; supports **split folio** (e.g., company pays room, guest pays incidentals) — [P2 for split, P1 for single folio].
- Charges post to folio from: room rate (auto, nightly), POS (restaurant/bar/room service), laundry, misc/manual charges.
- Payments: cash, POS card terminal (manual entry of reference), bank transfer (manual reference), Paystack, Flutterwave.
- Partial payments and deposits tracked against folio balance.
- VAT (7.5%) and Service Charge (configurable %, commonly 10%) applied per hotel policy — see `NIGERIA_CONTEXT.md`.
- Invoice/receipt generation as PDF, hotel-branded, with a sequential invoice number per property.
- Refunds with reason code and approver (role-gated).
- Daily cashier reconciliation: expected vs actual cash/POS totals per shift.

## 4. POS (Restaurant & Bar) — [P1]

- Multiple outlets per property (e.g., "Main Restaurant", "Pool Bar", "Lounge") each with its own menu and tables.
- Menu management: categories, items, price, tax/service-charge applicability, availability toggle (86'd items), modifiers (e.g., "no ice", "extra spicy").
- Table/order management: open table, add items, send to kitchen, hold/fire courses.
- Order can be billed to: cash/card at outlet, **or posted to a guest's room folio** (requires active checked-in booking lookup).
- Split bill by item or by guest count.
- Receipt/ticket printing (thermal printer support via browser print or ESC/POS network printer integration — abstracted behind a `PrinterService` interface so it can be swapped).
- Room service orders originate from POS or front desk, routed to kitchen with room number instead of table number.
- Void/comp item with reason code, role-gated (manager PIN override pattern).

## 5. Kitchen Display System (KDS) — [P1]

- Realtime ticket feed per station (kitchen, bar) showing incoming orders from POS/room service.
- Order states: New → Acknowledged → Preparing → Ready → Served/Picked-up.
- Timer per ticket (elapsed time), visual flag for orders exceeding a configurable SLA (e.g., 15 min).
- Bump/recall ticket.
- Falls back to a polling refresh if websocket/broadcast connection drops (resilience for unstable local networks — see `NIGERIA_CONTEXT.md`).

## 6. Housekeeping — [P1]

- Room status board shared with Front Desk (Dirty, Cleaning-in-progress, Clean/Inspected, Out-of-Service).
- Auto-generate cleaning task when a room is checked out.
- Assign tasks to housekeeping staff; staff can update status from a mobile-friendly view.
- Maintenance request flagging (e.g., "AC not working") with priority and assignment to maintenance staff — [P1 basic, P2 full work-order tracking].
- Inspection sign-off by supervisor before room returns to "Available".

## 7. Inventory & Procurement — [P1 core, P2 advanced]

- Stock items with unit of measure, category (food, beverage, housekeeping supplies, etc.), reorder level.
- Supplier directory.
- Purchase orders: create, approve, receive (updates stock on receipt).
- Stock deduction: recipe/BOM-linked deduction when a POS/kitchen item is sold — [P2, since recipe-costing is complex]. P1 ships manual stock adjustment (in/out) and low-stock alerts.
- Store requisition: department requests stock from central store (e.g., bar requests from main store) — [P2].
- Wastage/spoilage logging with reason.
- Stock valuation report (basic, weighted-average cost) — [P2].

## 8. Staff / HR — [P1]

- Employee records: name, role/department, contact, ID (NIN optional field), bank details for payroll, employment date, employment status.
- Departments configurable per property (Front Desk, Housekeeping, F&B, Kitchen, Security, Maintenance, Admin, etc.).
- Shift scheduling: assign staff to shifts (morning/afternoon/night or custom).
- Leave requests and approval workflow.
- Document storage (contract, ID copy) — basic file upload.

## 9. Attendance & Payroll — [P1 attendance, P2 full payroll]

- Clock-in/clock-out (manual entry by supervisor at P1; QR-code kiosk or biometric device integration hook at P2).
- Attendance report per staff/department/date range; lateness and absence flagging against assigned shift.
- Payroll computation: basic salary, allowances, deductions.
- Nigerian statutory deductions: PAYE (using current FIRS tax bands/consolidated relief allowance), pension (employee 8% / employer 10% of gross, configurable), NHF optional.
- Payslip generation (PDF).
- This module must be **configuration-driven** for tax bands/rates since these change — do not hardcode PAYE percentages in business logic; store in a settings table seeded with current values and clearly documented as "verify against current FIRS guidance before production payroll runs."

## 10. Reporting & Accounting — [P1 core, P2 advanced]

- Daily revenue report: room revenue, F&B revenue, other revenue, by payment method.
- Occupancy report: occupancy %, ADR (Average Daily Rate), RevPAR (Revenue per Available Room) — daily/weekly/monthly.
- Expense tracking: manual expense entry by category, department.
- Simple P&L snapshot (revenue − expenses) — [P2 for full accounting-grade P&L; P1 is a dashboard summary, not a GL].
- Export reports to Excel/PDF.
- Audit log: who did what, when, on financially/operationally sensitive actions (void, refund, rate override, discount).

## 11. Admin / Settings — [P1]

- Multi-property management (create/switch between properties, each with isolated data).
- Role & permission management UI.
- Hotel profile: name, logo, address, phone, tax ID, VAT/service-charge rates, currency display format.
- Payment gateway configuration (Paystack/Flutterwave API keys, per property).
- SMS/notification provider configuration.
- General numbering/sequencing config (invoice number prefix, reservation number prefix).

## 12. Guest Portal — [P2]

- Public-facing booking page per property (availability search, room selection, deposit payment via Paystack/Flutterwave).
- Guest login to view own booking/folio, request early check-in, etc.
- Automated booking confirmation via SMS/email.

## 13. Notifications — [P1 basic, P2 full]

- Booking confirmation SMS (P1: on request/manual trigger; P2: automatic).
- Low-stock alert to inventory officer.
- Shift/leave approval notifications.
- Uses SMS provider abstraction (Termii/Africa's Talking) — see `NIGERIA_CONTEXT.md`.

---

## 14. Non-Functional Requirements

### Performance
- Room status board and POS/KDS views must remain usable on low-bandwidth connections (target: functional on a 3G-equivalent connection; avoid large unoptimized JS bundles — code-split by Inertia page).
- Table/list pages paginate server-side (never load thousands of rows client-side).

### Reliability / Power & Connectivity
- See `NIGERIA_CONTEXT.md` §Power & Connectivity in full. Summary: sessions must not corrupt data on abrupt disconnect (frequent NEPA outages); forms should warn on unsaved changes; queue-based jobs (SMS, PDF generation) must retry gracefully after connectivity returns.

### Security
- Role-based access control enforced server-side via Policies on every endpoint — never trust client-side role checks alone.
- All financial actions (void, refund, discount, rate override) require role-gated approval and are logged to an audit trail.
- Passwords hashed (bcrypt/argon2 via Laravel defaults); consider PIN-based quick-auth for shared POS terminals **layered on top of**, not replacing, full account auth.
- CSRF protection standard via Laravel/Inertia.

### Localization
- Currency: NGN (₦) throughout, kobo-precision storage (see `NIGERIA_CONTEXT.md`).
- Timezone: Africa/Lagos (WAT, UTC+1) for all display; UTC storage.
- Date format: `DD/MM/YYYY` display (Nigerian convention), ISO storage.
- Language: English (Nigerian English conventions) for P1; architecture should not block future i18n (Pidgin, Hausa, Yoruba, Igbo) but full i18n is P3.

### Multi-Tenancy / Multi-Property
- Data isolation enforced at the model/query level (global scope on `hotel_id`), not just UI filtering.
- A user can have different roles on different properties (e.g., manager at Property A, front desk at Property B) — [P2]. P1 may assume one primary property per staff user with Super Admin able to see all.

### Auditability
- Every financially-sensitive mutation (charge, payment, refund, void, discount, rate override, payroll run) is recorded in an immutable audit log with actor, timestamp, before/after values.

### Testing & Quality
- See `TESTING.md`.

### Deployment
- Must run on commodity Nigerian hosting (cPanel/VPS, MySQL, PHP 8.3) without requiring exotic infrastructure. Redis/Reverb are recommended but the system should degrade gracefully to polling-based "realtime" if unavailable — do not hard-require Redis for the app to function.

---

## 15. Explicit Non-Requirements (P1)

- No hardware-specific biometric SDK integration (design the attendance module with a clean interface/hook point only).
- No OTA channel manager sync.
- No multi-currency accounting (display conversion only, if ever added).
- No native mobile app.
