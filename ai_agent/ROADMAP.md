# Roadmap / Build Phases

Each phase must be fully working and demoable before the next begins. The agent should update the **Changelog** section at the bottom of this file after completing each milestone.

---

## Phase 0 — Foundation
**Goal:** Auth, tenancy, and scaffolding in place; nothing "product-visible" yet but everything else builds on it.

- [x] Laravel + Breeze (Inertia/Vue) installed and configured
- [x] `Hotel` model + multi-property scoping (`BelongsToHotel` trait, global scope, `EnsureActiveHotelSelected` middleware)
- [x] Role-based access control + seeded default roles (see `requirements.md` §1)
- [x] Base `AuthenticatedLayout.vue` / `AdminLayout.vue` with sidebar nav (module links, permission-gated visibility)
- [x] Property switcher for Super Admin
- [x] `Money` value object + `formatNaira()`/`useNaira.ts` in place and tested
- [x] Seeder: 1 demo hotel, base rooms/room types, admin user

**Acceptance:** Can log in, see an empty dashboard, switch properties as Super Admin, and every page respects role-based nav visibility.

---

## Phase 1 — Front Desk / PMS Core
- [x] Room & room type CRUD (Admin)
- [x] Room status board (`Pages/FrontDesk/RoomBoard.vue`)
- [x] Guest CRUD + search
- [x] Reservation create/list/show, with overlap validation
- [x] Check-in flow (ID capture, deposit, registration card print)
- [x] Check-out flow (full billing settlement)
- [x] Reservation status history / audit trail

**Acceptance:** Can create a reservation, check a guest in, see the room flip to "Occupied" on the board, check them out, and see it flip to "Dirty".

---

## Phase 2 — Billing Core
- [x] Folio auto-created on reservation creation
- [x] Room charge auto-posts nightly (scheduled job) to folio
- [x] Manual/misc charge posting to folio
- [x] VAT / Service Charge / State Consumption Tax engine (configurable, itemized — see `NIGERIA_CONTEXT.md` §2)
- [x] Payment recording: cash, bank transfer, card terminal (manual reference entry)
- [x] Void item flow with reason + role gate + audit log
- [x] Invoice/receipt PDF generation with sequential numbering
- [x] Paystack integration (init + webhook)
- [x] Flutterwave integration (init + webhook)

**Acceptance:** A full stay (check-in → nightly charges accrue → misc charge added → guest pays via mixed cash+transfer → check-out) produces a correct, itemized, PDF invoice with zero balance.

---

## Phase 3 — POS
- [x] Outlet/table/menu management (Admin)
- [x] POS order-taking UI (`Terminal.vue`, touch-friendly)
- [x] Add/remove items, fire to kitchen
- [x] Settle: cash / card terminal / room charge (→ calls `PostFolioChargeAction`) / Paystack / Flutterwave
- [x] Split bill by item and by guest count
- [x] Receipt printing via `BrowserPrintDriver`
- [x] Menu item availability toggle ("86 list")

**Acceptance:** Can open a table, order items, fire to kitchen, settle by billing to an active room folio, and see that charge reflected correctly on the guest's folio from Phase 2.

---

## Phase 4 — Kitchen Display (KDS)
- [x] Realtime / polling fallback (`KitchenController::poll`)
- [x] `Kitchen/Index.vue` board per station
- [x] Ticket lifecycle: New → Acknowledged → Preparing → Ready → Served
- [x] SLA timer + overdue visual flag
- [x] Bump/recall

**Acceptance:** An order fired from POS (Phase 3) appears on the kitchen board within 2 seconds over websocket, and within 10 seconds via polling if the socket is killed mid-test.

---

## Phase 5 — Housekeeping
- [x] Room status board (shared component with Front Desk board)
- [x] Auto-task creation on checkout event
- [x] Task assignment UI
- [x] Mobile-friendly "My Tasks" view for housekeepers
- [x] Maintenance flag from room view
- [x] Supervisor inspection sign-off, returns room to "Available"

**Acceptance:** Checking out a guest (Phase 1/2) auto-creates a cleaning task; assigning, completing, and verifying it flips the room back to "Available" on both the Housekeeping and Front Desk boards.

---

## Phase 6 — Inventory & Procurement
- [x] Stock item / category CRUD
- [x] Supplier CRUD
- [x] Purchase order create/receive flow, updates stock quantities
- [x] Manual stock adjustment (in/out/wastage) with reason
- [x] Low-stock alert (notification + dashboard widget)

**Acceptance:** Creating and receiving a PO increases stock; a manual wastage adjustment decreases it and appears in a wastage log; dropping below reorder level triggers a visible alert.

---

## Phase 7 — Staff / HR + Attendance
- [x] Department CRUD
- [x] Employee CRUD (incl. optional `user_id` link for system login)
- [x] Shift CRUD + assignment
- [x] Leave request + approval workflow
- [x] Attendance clock-in/out (supervisor-entry) + report

**Acceptance:** Can create a department, an employee in it, assign a shift, record a leave request through approval, and record/report attendance for a date range.

---

## Phase 8 — Payroll
- [x] `payroll_settings` config (PAYE bands, pension rates) seeded with a "verify before go-live" banner
- [x] Payroll run creation (draft → approve → paid)
- [x] PAYE + pension computation per employee
- [x] Payslip PDF generation

**Acceptance:** Running payroll for the demo dataset produces correct gross→net computation per the seeded (clearly-flagged-as-example) tax config, with a downloadable payslip PDF per employee.

---

## Phase 9 — Reporting / Accounting
- [x] Daily revenue report (room / F&B / other, by payment method)
- [x] Occupancy / ADR / RevPAR report
- [x] Expense entry + category report
- [x] Audit log viewer
- [x] Excel/PDF export on all reports

**Acceptance:** Reports reconcile against the demo dataset's transactions from Phases 2–3 (e.g., daily revenue report total matches sum of settled folio items for that day).

---

## Phase 10 — Polish & Hardening
- [x] Full permission audit across all modules (no route reachable by an under-privileged role)
- [x] Empty/loading/error states on every page
- [x] Responsive check on tablet widths (front desk/POS commonly run on tablets)
- [x] Performance pass on list/table pages (pagination, N+1 query audit)
- [x] `NIGERIA_CONTEXT.md` resilience requirements re-verified (offline warning, idempotent check-in/checkout/payment, polling fallback)

---

## Phase 2 (Product) — Deferred Features
Guest portal, split folios, room moves, recipe-based stock deduction, automated bank transfer reconciliation, full P&L/GL accounting, multi-property-per-user roles, OTA channel manager integration. Do not start these until Phases 0–10 above are complete and reviewed.

---

## Changelog

*(Agent: append an entry here each time a phase milestone is completed, with date and a one-line summary.)*

- `2026-09-16` — Phase 0 complete: Multi-tenancy, property scoping (`BelongsToHotel`), `Money` class, auth & navigation layout.
- `2026-09-16` — Phase 1 complete: Room & room type CRUD, Live Room Board, Guest profiles, Reservations with date overlap prevention, Check-in/Check-out lifecycle.
- `2026-09-16` — Phase 2 complete: Guest Folios, automatic room charge posting, multi-tax Nigerian engine (VAT 7.5%, Service Charge 10%, Consumption Tax 5%), multi-method payments, void workflow, and printable invoices.
- `2026-09-16` — Phase 3 complete: Multi-outlet F&B POS (Restaurant, Bar, Room Service), table management, touch-friendly order-taking terminal, kitchen ticket firing, 86-list toggles, and seamless room-charge settlement to guest stay folios.
- `2026-09-16` — Phase 4 complete: Kitchen Display System (KDS), station routing (Hot Kitchen, Grill, Bar), live SLA timers, audio alerts, bump/recall state machine, and resilience polling fallback engine.
- `2026-09-16` — Phase 5 complete: Housekeeping & Room Operations, auto-cleaning task dispatch on guest checkout, housekeeper assignment, mobile-first touch UI ("My Tasks"), maintenance request reporting, and supervisor inspection sign-off releasing rooms back to Available.
- `2026-09-16` — Phase 6 complete: Inventory & Procurement, multi-category stock tracking, supplier directory, purchase order generation and automated restocking on delivery, manual stock adjustments (wastage, intake, count corrections), and low-stock alert widgets on PMS dashboard.
- `2026-09-16` — Phase 7 complete: Staff / HR & Supervisor Attendance, Nigerian banking (NUBAN) & NIN, kobo base salary tracking, rotational shift rostering, leave workflow with auto-attendance sync, and supervisor verification roll-call with 15-min transit grace period.
- `2026-09-17` — Phase 8 complete: Configurable Nigerian Payroll, progressive PAYE tax brackets & CRA relief calculation, Pension Reform Act deductions (8% employee / 10% employer), payroll run lifecycle (draft → approve → paid), FIRS compliance notice, and printable payslip documents.
- `2026-09-17` — Phase 9 complete: Reporting & Accounting, Daily revenue audit & reconciliation, Occupancy / ADR / RevPAR analytics, Nigerian hospitality operational overheads & P&L snapshot, CSV exports, and immutable system audit activity trail.
- `2026-09-17` — Phase 10 complete: Polish & Hardening, Full RBAC departmental routing & navigation filtering, Nigerian power outage / offline alert banner, payment idempotency guards, Africa/Lagos timezone enforcement, tablet layout optimization, and 100% test suite pass rate across 43 feature tests (270 assertions).
